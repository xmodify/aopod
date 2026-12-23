<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\MainSetting;
use App\Models\OpohDoctor;
use App\Services\OpohRecordsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * รายงานการใช้ยา OPOH ทั้งจังหวัด (สำหรับแท็บ "การใช้ยา OPOH" บน /web/opoh และ /manage/opoh)
 * และดึงรายเคสสดผ่าน Zero-Port Agent (เฉพาะผู้มีสิทธิ์เข้าถึงบริการ OPOH)
 */
class OpohDrugReportController extends Controller
{
    private const PTTYPE_GROUPS = [
        'ucs_incup'   => 'UC ในจังหวัด',
        'ucs_outprov' => 'UC ต่างจังหวัด',
        'ofc'         => 'ข้าราชการ (OFC)',
        'lgo'         => 'อปท. (LGO)',
        'sss'         => 'ประกันสังคม (SSS)',
        'other'       => 'อื่นๆ / ชำระเงิน',
    ];

    private function resolveHospitals(): array
    {
        $hubCode = trim((string) MainSetting::get('opoh_hub_hospcode', '10703')) ?: '10703';
        $excludeRaw = (string) MainSetting::get('opoh_exclude_hospcodes', '00025');
        $excludeCodes = array_values(array_filter(array_map('trim', explode(',', $excludeRaw))));

        $preferredOrder = [
            '10985' => 1, '10986' => 2, '10987' => 3, '10988' => 4, '10989' => 5, '10990' => 6,
        ];

        $all = Hospital::where('is_active', 1)->get(['hospcode', 'name']);
        $short = fn(string $name, string $code) => trim(str_replace('โรงพยาบาล', 'รพ.', trim($name))) ?: $code;

        $hubName = $hubCode;
        $community = [];
        foreach ($all as $h) {
            $hc = trim((string) $h->hospcode);
            if ($hc === '' || in_array($hc, $excludeCodes, true)) {
                continue;
            }
            if ($hc === $hubCode) {
                $hubName = $short((string) $h->name, $hc);
                continue;
            }
            $community[] = [
                'hospcode'   => $hc,
                'name'       => (string) $h->name,
                'short_name' => $short((string) $h->name, $hc),
                'order'      => $preferredOrder[$hc] ?? 999,
            ];
        }

        usort($community, fn($a, $b) => ($a['order'] <=> $b['order']) ?: strcmp($a['hospcode'], $b['hospcode']));

        return [
            'hub_code'        => $hubCode,
            'hub_name'        => $hubName,
            'community'       => $community,
            'community_codes' => array_column($community, 'hospcode'),
            'all_codes'       => array_merge(array_column($community, 'hospcode'), [$hubCode]),
        ];
    }

    /**
     * GET /web/opoh/drug-usage
     * ข้อมูลสรุปการใช้ยา OPOH สำหรับแสดงบน /web/opoh และ /manage/opoh
     */
    public function publicReport(Request $request)
    {
        $hosps = $this->resolveHospitals();
        $communityCodes = $hosps['community_codes'];
        $hubCode = $hosps['hub_code'];

        $budgetYear = (int) ($request->query('budget_year') ?: (Carbon::now()->month >= 10 ? Carbon::now()->year + 544 : Carbon::now()->year + 543));
        $fiscalStart = ($budgetYear - 544) . '-10-01';
        $fiscalEnd = ($budgetYear - 543) . '-09-30';

        $startDate = trim((string) $request->query('start_date', $fiscalStart)) ?: $fiscalStart;
        $endDate = trim((string) $request->query('end_date', $fiscalEnd)) ?: $fiscalEnd;
        $serviceType = strtoupper(trim((string) $request->query('service_type', 'ALL')));
        $doctorScope = strtoupper(trim((string) $request->query('doctor_scope', 'ALL'))); // ALL | OPOH | LOCAL
        $pttypeGroup = strtolower(trim((string) $request->query('pttype_group', 'all')));

        if (!Schema::hasTable('opoh_drugs') || !Schema::hasTable('opoh_drug_usage')) {
            return response()->json([
                'has_table'      => false,
                'hospitals'      => $hosps,
                'kpi'            => ['used_drugs' => 0, 'total_drugs' => 0, 'case_count' => 0, 'opd_cases' => 0, 'ipd_cases' => 0, 'rx_count' => 0, 'total_qty' => 0, 'total_price' => 0, 'total_cost' => 0],
                'monthly_trend'  => ['labels' => [], 'datasets' => [], 'total_price' => [], 'total_cost' => [], 'total_qty' => []],
                'top_drugs'      => [],
                'drug_matrix'    => [],
                'pttype_summary' => [],
            ]);
        }

        $specMap = Schema::hasTable('opoh_specialties')
            ? DB::table('opoh_specialties')->get(['spclty_code', 'name', 'color'])->keyBy('spclty_code')
            : collect();

        $drugCols = ['drug_code', 'drug_name', 'spclty_code', 'sort_order'];
        if (Schema::hasColumn('opoh_drugs', 'gpu_code')) {
            $drugCols[] = 'gpu_code';
        }
        $drugs = DB::table('opoh_drugs')
            ->where('is_active', 'Y')
            ->orderBy('sort_order')
            ->orderBy('drug_code')
            ->get($drugCols);

        $applyFilters = function ($q) use ($serviceType, $doctorScope, $pttypeGroup) {
            if (in_array($serviceType, ['OPD', 'IPD'], true)) {
                $q->where('service_type', $serviceType);
            }
            if ($doctorScope === 'OPOH') {
                $q->where('is_opoh_doctor', 'Y');
            } elseif ($doctorScope === 'LOCAL') {
                $q->where('is_opoh_doctor', 'N');
            }
            if ($pttypeGroup !== '' && $pttypeGroup !== 'all' && isset(self::PTTYPE_GROUPS[$pttypeGroup])) {
                $q->where('pttype_group', $pttypeGroup);
            }
            return $q;
        };

        // 1. ยอดช่วงที่เลือก (แยก drug_code × hospcode × service_type × pttype_group)
        $periodRows = $applyFilters(
            DB::table('opoh_drug_usage')->whereBetween('rxdate', [$startDate, $endDate])
        )->selectRaw('
            hospcode, drug_code, service_type, pttype_group,
            SUM(case_count) AS cases,
            SUM(rx_count) AS rxs,
            SUM(qty) AS qty,
            SUM(sum_price) AS price,
            SUM(sum_cost) AS cost
        ')->groupBy('hospcode', 'drug_code', 'service_type', 'pttype_group')->get();

        // สร้างโครงสร้างสรุป
        $kpi = [
            'used_drugs'  => 0,
            'total_drugs' => $drugs->count(),
            'case_count'  => 0,
            'opd_cases'   => 0,
            'ipd_cases'   => 0,
            'rx_count'    => 0,
            'total_qty'   => 0.0,
            'total_price' => 0.0,
            'total_cost'  => 0.0,
            'hub_price'   => 0.0,
            'hub_cost'    => 0.0,
            'hub_qty'     => 0.0,
        ];

        $emptyCell = fn() => ['cases' => 0, 'rx' => 0, 'qty' => 0.0, 'price' => 0.0, 'cost' => 0.0];

        $drugAgg = [];
        foreach ($drugs as $d) {
            $sp = $d->spclty_code ? ($specMap[$d->spclty_code] ?? null) : null;
            $byHosp = [];
            foreach ($communityCodes as $hc) {
                $byHosp[$hc] = $emptyCell();
            }
            $drugAgg[$d->drug_code] = [
                'drug_code'    => $d->drug_code,
                'drug_name'    => $d->drug_name,
                'gpu_code'     => $d->gpu_code ?? null,
                'spclty_code'  => $d->spclty_code,
                'spclty_name'  => $sp->name ?? null,
                'spclty_color' => $sp->color ?? '#64748b',
                'total_cases'  => 0,
                'total_rx'     => 0,
                'total_qty'    => 0.0,
                'total_price'  => 0.0,
                'total_cost'   => 0.0,
                'by_hosp'      => $byHosp,
                'hub'          => $emptyCell(),
            ];
        }

        $ptAgg = [];
        foreach (self::PTTYPE_GROUPS as $gk => $gLabel) {
            $byHosp = [];
            foreach ($communityCodes as $hc) {
                $byHosp[$hc] = $emptyCell();
            }
            $ptAgg[$gk] = [
                'group_code'  => $gk,
                'group_name'  => $gLabel,
                'total_cases' => 0,
                'total_rx'    => 0,
                'total_qty'   => 0.0,
                'total_price' => 0.0,
                'total_cost'  => 0.0,
                'by_hosp'     => $byHosp,
                'hub'         => $emptyCell(),
            ];
        }

        $usedDrugSet = [];
        foreach ($periodRows as $r) {
            $hc = (string) $r->hospcode;
            $dc = (string) $r->drug_code;
            $pg = isset(self::PTTYPE_GROUPS[$r->pttype_group]) ? $r->pttype_group : 'other';
            $cases = (int) $r->cases;
            $rxs = (int) $r->rxs;
            $qty = (float) $r->qty;
            $price = (float) $r->price;
            $cost = (float) $r->cost;

            $isCommunity = in_array($hc, $communityCodes, true);
            $isHub = ($hc === $hubCode);

            if ($isCommunity) {
                if ($qty != 0 || $price != 0) {
                    $usedDrugSet[$dc] = true;
                }
                $kpi['case_count'] += $cases;
                if ($r->service_type === 'IPD') {
                    $kpi['ipd_cases'] += $cases;
                } else {
                    $kpi['opd_cases'] += $cases;
                }
                $kpi['rx_count'] += $rxs;
                $kpi['total_qty'] += $qty;
                $kpi['total_price'] += $price;
                $kpi['total_cost'] += $cost;

                if (isset($drugAgg[$dc])) {
                    $drugAgg[$dc]['total_cases'] += $cases;
                    $drugAgg[$dc]['total_rx'] += $rxs;
                    $drugAgg[$dc]['total_qty'] += $qty;
                    $drugAgg[$dc]['total_price'] += $price;
                    $drugAgg[$dc]['total_cost'] += $cost;
                    $drugAgg[$dc]['by_hosp'][$hc]['cases'] += $cases;
                    $drugAgg[$dc]['by_hosp'][$hc]['rx'] += $rxs;
                    $drugAgg[$dc]['by_hosp'][$hc]['qty'] += $qty;
                    $drugAgg[$dc]['by_hosp'][$hc]['price'] += $price;
                    $drugAgg[$dc]['by_hosp'][$hc]['cost'] += $cost;
                }
                $ptAgg[$pg]['total_cases'] += $cases;
                $ptAgg[$pg]['total_rx'] += $rxs;
                $ptAgg[$pg]['total_qty'] += $qty;
                $ptAgg[$pg]['total_price'] += $price;
                $ptAgg[$pg]['total_cost'] += $cost;
                $ptAgg[$pg]['by_hosp'][$hc]['cases'] += $cases;
                $ptAgg[$pg]['by_hosp'][$hc]['rx'] += $rxs;
                $ptAgg[$pg]['by_hosp'][$hc]['qty'] += $qty;
                $ptAgg[$pg]['by_hosp'][$hc]['price'] += $price;
                $ptAgg[$pg]['by_hosp'][$hc]['cost'] += $cost;
            } elseif ($isHub) {
                $kpi['hub_price'] += $price;
                $kpi['hub_cost'] += $cost;
                $kpi['hub_qty'] += $qty;
                if (isset($drugAgg[$dc])) {
                    $drugAgg[$dc]['hub']['cases'] += $cases;
                    $drugAgg[$dc]['hub']['rx'] += $rxs;
                    $drugAgg[$dc]['hub']['qty'] += $qty;
                    $drugAgg[$dc]['hub']['price'] += $price;
                    $drugAgg[$dc]['hub']['cost'] += $cost;
                }
                $ptAgg[$pg]['hub']['cases'] += $cases;
                $ptAgg[$pg]['hub']['rx'] += $rxs;
                $ptAgg[$pg]['hub']['qty'] += $qty;
                $ptAgg[$pg]['hub']['price'] += $price;
                $ptAgg[$pg]['hub']['cost'] += $cost;
            }
        }

        $kpi['used_drugs'] = count($usedDrugSet);
        $kpi['total_qty'] = round($kpi['total_qty'], 2);
        $kpi['total_price'] = round($kpi['total_price'], 2);
        $kpi['total_cost'] = round($kpi['total_cost'], 2);
        $kpi['hub_price'] = round($kpi['hub_price'], 2);
        $kpi['hub_cost'] = round($kpi['hub_cost'], 2);
        $kpi['hub_qty'] = round($kpi['hub_qty'], 2);

        $drugMatrix = array_values($drugAgg);
        // Top 5 ยา OPOH (รพช.) ตามมูลค่าขาย
        $topDrugs = array_values(array_filter($drugMatrix, fn($d) => $d['total_price'] > 0 || $d['total_qty'] > 0));
        usort($topDrugs, fn($a, $b) => $b['total_price'] <=> $a['total_price']);
        $topDrugs = array_slice($topDrugs, 0, 5);

        // 2. แนวโน้มรายเดือนทั้งปีงบประมาณ (ต.ค. - ก.ย.) แยกสีตาม รพช.
        $thaiShortMonths = [10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.', 1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.', 5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.', 9 => 'ก.ย.'];
        $monthKeys = [];
        $monthLabels = [];
        foreach ([10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9] as $m) {
            $ceYear = $m >= 10 ? ($budgetYear - 544) : ($budgetYear - 543);
            $beShort = substr((string) ($ceYear + 543), -2);
            $monthKeys[] = sprintf('%04d-%02d', $ceYear, $m);
            $monthLabels[] = $thaiShortMonths[$m] . ' ' . $beShort;
        }

        $monthlyRows = $applyFilters(
            DB::table('opoh_drug_usage')
                ->whereBetween('rxdate', [$fiscalStart, $fiscalEnd])
                ->whereIn('hospcode', $communityCodes ?: ['__none__'])
        )->selectRaw("DATE_FORMAT(rxdate, '%Y-%m') AS ym, hospcode, SUM(sum_price) AS price, SUM(sum_cost) AS cost, SUM(qty) AS qty")
            ->groupByRaw("DATE_FORMAT(rxdate, '%Y-%m'), hospcode")
            ->get();

        $mIndex = array_flip($monthKeys);
        $palette = ['#0ea5e9', '#10b981', '#8b5cf6', '#f59e0b', '#ec4899', '#06b6d4', '#6366f1', '#ef4444'];
        $hospSeriesPrice = [];
        $hospSeriesCost = [];
        $hospSeriesQty = [];
        foreach ($hosps['community'] as $i => $h) {
            $hc = $h['hospcode'];
            $hospSeriesPrice[$hc] = array_fill(0, 12, 0.0);
            $hospSeriesCost[$hc] = array_fill(0, 12, 0.0);
            $hospSeriesQty[$hc] = array_fill(0, 12, 0.0);
        }
        $totalMonthlyPrice = array_fill(0, 12, 0.0);
        $totalMonthlyCost = array_fill(0, 12, 0.0);
        $totalMonthlyQty = array_fill(0, 12, 0.0);

        foreach ($monthlyRows as $mr) {
            if (!isset($mIndex[$mr->ym]) || !isset($hospSeriesPrice[$mr->hospcode])) {
                continue;
            }
            $idx = $mIndex[$mr->ym];
            $p = round((float) $mr->price, 2);
            $c = round((float) $mr->cost, 2);
            $q = round((float) $mr->qty, 2);
            $hospSeriesPrice[$mr->hospcode][$idx] += $p;
            $hospSeriesCost[$mr->hospcode][$idx] += $c;
            $hospSeriesQty[$mr->hospcode][$idx] += $q;
            $totalMonthlyPrice[$idx] += $p;
            $totalMonthlyCost[$idx] += $c;
            $totalMonthlyQty[$idx] += $q;
        }

        $datasets = [];
        foreach ($hosps['community'] as $i => $h) {
            $hc = $h['hospcode'];
            $datasets[] = [
                'hospcode' => $hc,
                'label'    => $h['short_name'],
                'color'    => $palette[$i % count($palette)],
                'price'    => $hospSeriesPrice[$hc],
                'cost'     => $hospSeriesCost[$hc],
                'qty'      => $hospSeriesQty[$hc],
            ];
        }

        return response()->json([
            'has_table'      => true,
            'budget_year'    => $budgetYear,
            'start_date'     => $startDate,
            'end_date'       => $endDate,
            'hospitals'      => $hosps,
            'kpi'            => $kpi,
            'monthly_trend'  => [
                'labels'      => $monthLabels,
                'datasets'    => $datasets,
                'total_price' => array_map(fn($v) => round($v, 2), $totalMonthlyPrice),
                'total_cost'  => array_map(fn($v) => round($v, 2), $totalMonthlyCost),
                'total_qty'   => array_map(fn($v) => round($v, 2), $totalMonthlyQty),
            ],
            'top_drugs'      => $topDrugs,
            'drug_matrix'    => $drugMatrix,
            'pttype_summary' => array_values($ptAgg),
        ]);
    }

    private function buildLiveDrugQueryParams(Request $request): array
    {
        abort_unless(Auth::check() && Auth::user()->canAccessOpoh(), 403, 'คุณไม่มีสิทธิ์ดูรายเคสการใช้ยา OPOH');

        $hospcode = trim((string) $request->query('hospcode', ''));
        $drugCode = trim((string) $request->query('drug_code', ''));
        $startDate = trim((string) $request->query('start_date', Carbon::now()->startOfMonth()->toDateString()));
        $endDate = trim((string) $request->query('end_date', Carbon::now()->toDateString()));
        $serviceType = strtoupper(trim((string) $request->query('service_type', 'ALL')));
        $pttypeGroup = strtolower(trim((string) $request->query('pttype_group', 'all')));
        $doctorScope = strtoupper(trim((string) $request->query('doctor_scope', 'ALL')));

        abort_if($hospcode === '', 422, 'กรุณาระบุรหัสโรงพยาบาล');

        $icQuery = DB::table('master_drugitems')
            ->where('hospcode', $hospcode)
            ->whereNotNull('opoh_drug_code')
            ->where('opoh_drug_code', '!=', '');
        if ($drugCode !== '' && $drugCode !== 'ALL') {
            $icQuery->where('opoh_drug_code', $drugCode);
        }
        $icodes = $icQuery->pluck('icode')->unique()->values()->all();

        $hosp = Hospital::where('hospcode', $hospcode)->first(['hospcode', 'name']);
        $drugObj = ($drugCode !== '' && $drugCode !== 'ALL')
            ? DB::table('opoh_drugs')->where('drug_code', $drugCode)->first(['drug_code', 'drug_name'])
            : null;

        $doctors = OpohDoctor::active()->get(['cid', 'licenseno']);
        $provCodes = DB::table('hospitals')->where('hospcode', 'not like', '00%')->pluck('hospcode')->all();

        return [
            'hospcode'  => $hospcode,
            'hosp_name' => $hosp ? str_replace('โรงพยาบาล', 'รพ.', $hosp->name) : $hospcode,
            'drug_code' => $drugCode ?: 'ALL',
            'drug_name' => $drugObj ? $drugObj->drug_name : 'ยา OPOH ทั้งหมด',
            'params'    => [
                'icodes'               => $icodes,
                'start_date'           => $startDate,
                'end_date'             => $endDate,
                'service_type'         => $serviceType,
                'pttype_group'         => $pttypeGroup,
                'doctor_filter'        => $doctorScope,
                'opoh_doctor_cids'     => $doctors->pluck('cid')->filter()->unique()->values()->all(),
                'opoh_doctor_licenses' => $doctors->pluck('licenseno')->filter()->unique()->values()->all(),
                'province_hospcodes'   => $provCodes,
                'search'               => trim((string) $request->query('search', '')),
                'offset'               => max(0, (int) $request->query('offset', 0)),
                'limit'                => min(5000, max(1, (int) $request->query('limit', 500))),
            ],
        ];
    }

    /**
     * GET /manage/opoh/drug-records — ดึงรายเคสการใช้ยา OPOH สดจาก Agent ของ รพ. (Zero-Port)
     */
    public function liveRecords(Request $request, OpohRecordsService $svc)
    {
        $ctx = $this->buildLiveDrugQueryParams($request);
        if (empty($ctx['params']['icodes'])) {
            return response()->json([
                'success'   => true,
                'hosp_name' => $ctx['hosp_name'],
                'drug_name' => $ctx['drug_name'],
                'rows'      => [],
                'total'     => 0,
                'summary'   => ['total_rows' => 0, 'total_cases' => 0, 'total_qty' => 0, 'total_price' => 0, 'total_cost' => 0],
                'message'   => 'โรงพยาบาลนี้ยังไม่ได้จับคู่ icode สำหรับยา OPOH ที่เลือก',
            ]);
        }

        $res = $svc->fetch($ctx['hospcode'], $ctx['params'], 25000, 'opoh_drug_records');
        if (!$res['success']) {
            return response()->json([
                'success'   => false,
                'hosp_name' => $ctx['hosp_name'],
                'drug_name' => $ctx['drug_name'],
                'message'   => $res['message'],
            ], 502);
        }

        $data = $res['data'] ?? [];
        return response()->json([
            'success'   => true,
            'hosp_name' => $ctx['hosp_name'],
            'drug_name' => $ctx['drug_name'],
            'rows'      => $data['rows'] ?? [],
            'total'     => (int) ($data['total'] ?? 0),
            'summary'   => $data['summary'] ?? ['total_rows' => 0, 'total_cases' => 0, 'total_qty' => 0, 'total_price' => 0, 'total_cost' => 0],
        ]);
    }

    /**
     * GET /manage/opoh/drug-records/export — ส่งออกรายเคสการใช้ยา OPOH สดเป็น CSV (UTF-8 BOM)
     */
    public function exportLiveRecords(Request $request, OpohRecordsService $svc)
    {
        $ctx = $this->buildLiveDrugQueryParams($request);
        $ctx['params']['offset'] = 0;
        $ctx['params']['limit'] = 5000;

        $res = empty($ctx['params']['icodes'])
            ? ['success' => true, 'data' => ['rows' => []]]
            : $svc->fetch($ctx['hospcode'], $ctx['params'], 30000, 'opoh_drug_records');

        if (!$res['success']) {
            abort(502, $res['message']);
        }

        $rows = $res['data']['rows'] ?? [];
        $filename = 'opoh_drug_records_' . $ctx['hospcode'] . '_' . $ctx['drug_code'] . '_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows, $ctx) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'โรงพยาบาล', 'วันที่สั่งยา', 'เวลา', 'ประเภท', 'HN', 'VN', 'AN', 'ชื่อ-สกุลผู้ป่วย',
                'icode', 'ชื่อยา', 'จำนวน', 'หน่วย', 'ราคา/หน่วย', 'มูลค่าขาย (บาท)',
                'ต้นทุน/หน่วย', 'มูลค่าต้นทุน (บาท)', 'สิทธิการรักษา', 'กลุ่มสิทธิ', 'แพทย์ผู้สั่ง', 'แพทย์ OPOH',
            ]);
            foreach ($rows as $r) {
                fputcsv($out, array_map([$this, 'sanitizeCsvCell'], [
                    $ctx['hosp_name'],
                    $r['rxdate'] ?? '',
                    $r['rxtime'] ?? '',
                    $r['service_type'] ?? '',
                    $r['hn'] ?? '',
                    $r['vn'] ?? '',
                    $r['an'] ?? '',
                    $r['patient_name'] ?? '',
                    $r['icode'] ?? '',
                    $r['drug_name'] ?? '',
                    $r['qty'] ?? 0,
                    $r['units'] ?? '',
                    $r['unitprice'] ?? 0,
                    $r['sum_price'] ?? 0,
                    $r['unitcost'] ?? 0,
                    $r['sum_cost'] ?? 0,
                    $r['pttype_name'] ?? '',
                    self::PTTYPE_GROUPS[$r['pttype_group'] ?? 'other'] ?? ($r['pttype_group'] ?? ''),
                    $r['doctor_name'] ?? '',
                    ($r['is_opoh_doctor'] ?? 'N') === 'Y' ? 'ใช่' : 'ไม่ใช่',
                ]));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Neutralize spreadsheet formula characters (CSV Formula Injection / CWE-1236).
     */
    protected function sanitizeCsvCell($value)
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        $first = $value[0];
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
