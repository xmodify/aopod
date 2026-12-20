<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardClaimController extends Controller
{
    /**
     * นิยามกองทุน OPD จัดกลุ่มตามหมวดสิทธิ (ตรงตามตรรกะ H-RiMS ไม่นับซ้ำซ้อน)
     */
    private const OPD_FUNDS = [
        // หมวดบัตรทอง / กองทุนเฉพาะ
        'ppfs'        => ['label' => 'PP Fee Schedule',         'cat' => 'ucs',   'cat_label' => 'บัตรทอง / กองทุนเฉพาะ'],
        'uccr'        => ['label' => 'UC - บริการเฉพาะ CR',     'cat' => 'ucs',   'cat_label' => 'บัตรทอง / กองทุนเฉพาะ'],
        'herb'        => ['label' => 'UC - สมุนไพร 32 รายการ',  'cat' => 'ucs',   'cat_label' => 'บัตรทอง / กองทุนเฉพาะ'],
        'uc_ddsa'     => ['label' => 'UC - บริการเฉพาะ DDSA',   'cat' => 'ucs',   'cat_label' => 'บัตรทอง / กองทุนเฉพาะ'],
        'ucs_outprov' => ['label' => 'UC - OP ต่างจังหวัด',     'cat' => 'ucs',   'cat_label' => 'บัตรทอง / กองทุนเฉพาะ'],
        'stp_outcup'  => ['label' => 'STP - OP นอก CUP',        'cat' => 'ucs',   'cat_label' => 'บัตรทอง / กองทุนเฉพาะ'],
        // หมวดข้าราชการ / อปท. / รัฐวิสาหกิจ
        'ofc'         => ['label' => 'OFC กรมบัญชีกลาง',        'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'lgo'         => ['label' => 'LGO อปท.',                'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'bkk'         => ['label' => 'BKK กทม.',                'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'bmt'         => ['label' => 'BMT ขสมก.',               'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'srt'         => ['label' => 'SRT การรถไฟฯ',            'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        // หมวดประกันสังคม
        'sss'         => ['label' => 'SSS ประกันสังคม',         'cat' => 'sss',   'cat_label' => 'ประกันสังคม'],
        'sss_hc'      => ['label' => 'SSS ค่าใช้จ่ายสูง',       'cat' => 'sss',   'cat_label' => 'ประกันสังคม'],
        // หมวดกองทุนพิเศษอื่น
        'kidney'      => ['label' => 'บริการฟอกไต (Kidney)',    'cat' => 'other', 'cat_label' => 'บริการฟอกไต'],
    ];

    /**
     * นิยามกองทุน IPD จัดกลุ่มตามหมวดสิทธิ
     */
    private const IPD_FUNDS = [
        'ucs_incup'   => ['label' => 'UC - IP ใน CUP',          'cat' => 'ucs',   'cat_label' => 'บัตรทอง / STP'],
        'ucs_outcup'  => ['label' => 'UC - IP นอก CUP',         'cat' => 'ucs',   'cat_label' => 'บัตรทอง / STP'],
        'stp'         => ['label' => 'STP - IP',                'cat' => 'ucs',   'cat_label' => 'บัตรทอง / STP'],
        'ofc'         => ['label' => 'OFC กรมบัญชีกลาง',        'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'lgo'         => ['label' => 'LGO อปท.',                'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'bkk'         => ['label' => 'BKK กทม.',                'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'bmt'         => ['label' => 'BMT ขสมก.',               'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'srt'         => ['label' => 'SRT การรถไฟฯ',            'cat' => 'gov',   'cat_label' => 'ข้าราชการ / อปท. / รัฐวิสาหกิจ'],
        'sss'         => ['label' => 'SSS ประกันสังคม',         'cat' => 'sss',   'cat_label' => 'ประกันสังคม'],
    ];

    private const HOSPITALS = [
        '10985' => 'รพ.ชานุมาน',
        '10986' => 'รพ.ปทุมราชวงศา',
        '10987' => 'รพ.พนา',
        '10988' => 'รพ.เสนางคนิคม',
        '10989' => 'รพ.หัวตะพาน',
        '10990' => 'รพ.ลืออำนาจ',
        '10703' => 'รพ.อำนาจเจริญ',
    ];

    public function index(Request $request)
    {
        $budget_year_select = DB::table('budget_year')
            ->select('LEAVE_YEAR_ID', 'LEAVE_YEAR_NAME')
            ->orderByDesc('LEAVE_YEAR_ID')
            ->limit(5)
            ->get();

        $budget_year_now = DB::table('budget_year')
            ->whereDate('DATE_END', '>=', date('Y-m-d'))
            ->whereDate('DATE_BEGIN', '<=', date('Y-m-d'))
            ->value('LEAVE_YEAR_ID');

        $budget_year = $request->input('budget_year') ?: ($budget_year_now ?: optional($budget_year_select->first())->LEAVE_YEAR_ID);
        $yearRow = DB::table('budget_year')->where('LEAVE_YEAR_ID', $budget_year)->first();
        $start_date = $yearRow->DATE_BEGIN ?? Carbon::now()->startOfYear()->toDateString();
        $end_date   = $yearRow->DATE_END   ?? Carbon::now()->endOfYear()->toDateString();

        $month = (int) $request->input('month');
        $month = ($month >= 1 && $month <= 12) ? $month : null;

        $activeTab = $request->input('tab') === 'ipd' ? 'ipd' : 'opd';

        // รายชื่อ รพ. (ใช้ลำดับมาตรฐานของจังหวัด + fallback ชื่อจาก hospital_config)
        $cfgNames = DB::table('hospital_config')->pluck('hospname', 'hospcode')->toArray();
        $hospitals = [];
        foreach (self::HOSPITALS as $code => $short) {
            $codeStr = (string) $code;
            $hospitals[] = [
                'code'  => $codeStr,
                'short' => $short,
                'full'  => $cfgNames[$codeStr] ?? $cfgNames[(int) $codeStr] ?? $short,
            ];
        }

        // สร้างรายการ 12 เดือนของปีงบประมาณ (ต.ค. - ก.ย.)
        $thaiMonths = [
            1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
            5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
            9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
        ];
        $monthsMeta = [];
        $cursor = Carbon::parse($start_date)->startOfMonth();
        $limitEnd = Carbon::parse($end_date)->startOfMonth();
        while ($cursor <= $limitEnd && count($monthsMeta) < 12) {
            $mNo = (int) $cursor->month;
            $monthsMeta[] = [
                'ym'    => $cursor->format('Y-m'),
                'no'    => $mNo,
                'label' => $thaiMonths[$mNo] . ' ' . substr((string) ($cursor->year + 543), -2),
            ];
            $cursor->addMonth();
        }

        // ดึงข้อมูลรายเดือน x รพ. x กองทุน ของ claim_opd
        $opdRows = [];
        $opdUpdated = [];
        $latestOpd = null;
        if (Schema::hasTable('claim_opd')) {
            $opdRows = DB::table('claim_opd')
                ->whereBetween('vstdate', [$start_date, $end_date])
                ->selectRaw("
                    hospcode,
                    DATE_FORMAT(vstdate, '%Y-%m') AS ym,
                    MONTH(vstdate) AS month_no,
                    claim_group,
                    COALESCE(SUM(visit_total), 0) AS case_total,
                    COALESCE(SUM(visit_claim), 0) AS case_claim,
                    COALESCE(SUM(inc_total), 0)   AS inc_total,
                    COALESCE(SUM(inc_claim), 0)   AS inc_claim,
                    COALESCE(SUM(inc_receive), 0) AS inc_receive
                ")
                ->groupBy('hospcode', DB::raw("DATE_FORMAT(vstdate, '%Y-%m')"), DB::raw('MONTH(vstdate)'), 'claim_group')
                ->get()
                ->map(fn ($r) => [
                    'h'   => (string) $r->hospcode,
                    'ym'  => (string) $r->ym,
                    'm'   => (int) $r->month_no,
                    'g'   => (string) $r->claim_group,
                    'ct'  => (int) $r->case_total,
                    'cc'  => (int) $r->case_claim,
                    'it'  => round((float) $r->inc_total, 2),
                    'ic'  => round((float) $r->inc_claim, 2),
                    'ir'  => round((float) $r->inc_receive, 2),
                ])->all();

            $opdUpdated = DB::table('claim_opd')
                ->select('hospcode', DB::raw('MAX(updated_at) AS last_at'))
                ->groupBy('hospcode')
                ->pluck('last_at', 'hospcode')
                ->toArray();
            $latestOpd = DB::table('claim_opd')->max('updated_at');
        }

        // ดึงข้อมูลรายเดือน x รพ. x กองทุน ของ claim_ipd
        $ipdRows = [];
        $ipdUpdated = [];
        $latestIpd = null;
        if (Schema::hasTable('claim_ipd')) {
            $ipdRows = DB::table('claim_ipd')
                ->whereBetween('dchdate', [$start_date, $end_date])
                ->selectRaw("
                    hospcode,
                    DATE_FORMAT(dchdate, '%Y-%m') AS ym,
                    MONTH(dchdate) AS month_no,
                    claim_group,
                    COALESCE(SUM(an_total), 0)    AS case_total,
                    COALESCE(SUM(an_claim), 0)    AS case_claim,
                    COALESCE(SUM(adjrw_total), 0) AS adjrw_total,
                    COALESCE(SUM(adjrw_claim), 0) AS adjrw_claim,
                    COALESCE(SUM(inc_total), 0)   AS inc_total,
                    COALESCE(SUM(inc_claim), 0)   AS inc_claim,
                    COALESCE(SUM(inc_receive), 0) AS inc_receive
                ")
                ->groupBy('hospcode', DB::raw("DATE_FORMAT(dchdate, '%Y-%m')"), DB::raw('MONTH(dchdate)'), 'claim_group')
                ->get()
                ->map(fn ($r) => [
                    'h'   => (string) $r->hospcode,
                    'ym'  => (string) $r->ym,
                    'm'   => (int) $r->month_no,
                    'g'   => (string) $r->claim_group,
                    'ct'  => (int) $r->case_total,
                    'cc'  => (int) $r->case_claim,
                    'rt'  => round((float) $r->adjrw_total, 4),
                    'rc'  => round((float) $r->adjrw_claim, 4),
                    'it'  => round((float) $r->inc_total, 2),
                    'ic'  => round((float) $r->inc_claim, 2),
                    'ir'  => round((float) $r->inc_receive, 2),
                ])->all();

            $ipdUpdated = DB::table('claim_ipd')
                ->select('hospcode', DB::raw('MAX(updated_at) AS last_at'))
                ->groupBy('hospcode')
                ->pluck('last_at', 'hospcode')
                ->toArray();
            $latestIpd = DB::table('claim_ipd')->max('updated_at');
        }

        // รองรับ claim_group ใหม่ที่ H-RiMS อาจส่งเพิ่มเข้ามาในอนาคตโดยอัตโนมัติ
        $opdFunds = self::OPD_FUNDS;
        foreach ($opdRows as $r) {
            if (!isset($opdFunds[$r['g']])) {
                $opdFunds[$r['g']] = ['label' => strtoupper($r['g']), 'cat' => 'other', 'cat_label' => 'กองทุนพิเศษอื่น'];
            }
        }
        $ipdFunds = self::IPD_FUNDS;
        foreach ($ipdRows as $r) {
            if (!isset($ipdFunds[$r['g']])) {
                $ipdFunds[$r['g']] = ['label' => strtoupper($r['g']), 'cat' => 'other', 'cat_label' => 'กองทุนอื่น'];
            }
        }

        $latestClaim = collect([$latestOpd, $latestIpd])->filter()->max();
        $yearName = $budget_year_select->firstWhere('LEAVE_YEAR_ID', $budget_year)->LEAVE_YEAR_NAME ?? ('ปีงบประมาณ ' . $budget_year);

        $claimPayload = [
            'year'        => (string) $budget_year,
            'yearName'    => (string) $yearName,
            'month'       => $month,
            'activeTab'   => $activeTab,
            'hospitals'   => $hospitals,
            'months'      => $monthsMeta,
            'opdFunds'    => $opdFunds,
            'ipdFunds'    => $ipdFunds,
            'opdRows'     => $opdRows,
            'ipdRows'     => $ipdRows,
            'opdUpdated'  => $opdUpdated,
            'ipdUpdated'  => $ipdUpdated,
        ];

        return view('dashboard_claim', compact(
            'budget_year_select',
            'budget_year',
            'yearName',
            'month',
            'activeTab',
            'hospitals',
            'latestClaim',
            'claimPayload'
        ));
    }
}
