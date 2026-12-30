<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\Opd;
use App\Models\Ipd;
use App\Models\MainSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AgentWebController extends Controller
{
    /**
     * Show Agent Management Dashboard for Admin.
     */
    public function index()
    {
        $hospitals = Hospital::orderBy('hospcode')->get();

        // Aggregated Master Data stats per hospital (avoid N+1)
        $deptTable = Schema::hasTable('master_department') ? 'master_department' : 'clinic_department';
        $clinicDepStats = [];
        if (Schema::hasTable($deptTable)) {
            $q = DB::table($deptTable)->select('hospcode');
            if (Schema::hasColumn($deptTable, 'is_active')) {
                $q->where('is_active', 'Y');
            }
            $clinicDepStats = $q
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw("SUM(CASE WHEN clinic_code IS NOT NULL AND clinic_code != '' THEN 1 ELSE 0 END) AS mapped")
                ->selectRaw('MAX(updated_at) AS last_sync')
                ->groupBy('hospcode')
                ->get()
                ->keyBy('hospcode');
        }

        $masterCountByHosp = function (string $table): array {
            if (!Schema::hasTable($table)) {
                return [];
            }
            $q = DB::table($table)->select('hospcode');
            if (Schema::hasColumn($table, 'is_active')) {
                $q->where('is_active', 'Y');
            }
            return $q->selectRaw('COUNT(*) AS total, MAX(updated_at) AS last_sync')
                ->groupBy('hospcode')
                ->get()
                ->keyBy('hospcode')
                ->all();
        };

        $drugStats   = $masterCountByHosp('master_drugitems');
        $labStats    = $masterCountByHosp('master_labitems');
        $pttypeStats = $masterCountByHosp('master_pttype');
        $doctorStats = $masterCountByHosp('master_doctor');

        $agentList = [];
        foreach ($hospitals as $hosp) {
            $hcode = $hosp->hospcode ?? $hosp->hcode;
            
            // Get live heartbeat from cache
            $heartbeat = Cache::get("agent_heartbeat_{$hcode}");
            
            // Check last OPD / IPD record date in DB
            $lastOpd = Opd::where('hospcode', $hcode)->orderBy('vstdate', 'desc')->first(['vstdate', 'updated_at']);
            $lastIpd = Ipd::where('hospcode', $hcode)->orderBy('dchdate', 'desc')->first(['dchdate', 'updated_at']);

            // Get active Sanctum Token
            $tokenObj = $hosp->tokens()->latest()->first();

            // Status online if heartbeat received in last 2.5 minutes (150 seconds)
            $isOnline = false;
            if ($heartbeat && !empty($heartbeat['updated_at'])) {
                $lastTime = strtotime($heartbeat['updated_at']);
                if ((time() - $lastTime) < 150) {
                    $isOnline = true;
                }
            }

            $agentUrl = $hosp->agent_url ?? ($heartbeat['agent_url'] ?? null);
            if (!$agentUrl && !empty($heartbeat['ip'])) {
                $port = $heartbeat['port'] ?? 8989;
                $host = in_array($heartbeat['ip'], ['127.0.0.1', '::1']) ? '127.0.0.1' : $heartbeat['ip'];
                $agentUrl = "http://{$host}:{$port}";
            }

            $lastErrObj = Cache::get("agent_last_error_{$hcode}") ?? ($heartbeat['last_error'] ?? null);
            $lastErrMsg = is_array($lastErrObj) ? ($lastErrObj['error'] ?? null) : $lastErrObj;

            $clinicStat = $clinicDepStats[$hcode] ?? null;
            $drugStat   = $drugStats[$hcode] ?? null;
            $labStat    = $labStats[$hcode] ?? null;
            $pttypeStat = $pttypeStats[$hcode] ?? null;
            $doctorStat = $doctorStats[$hcode] ?? null;

            $agentList[] = [
                'hospital'          => $hosp,
                'hcode'             => $hcode,
                'name'              => $hosp->name ?? $hosp->hospname ?? $hcode,
                'is_online'         => $isOnline,
                'heartbeat'         => $heartbeat,
                'agent_url'         => $agentUrl,
                'last_error'        => $lastErrMsg,
                'has_token'         => !empty($hosp->getRawOriginal('token_api')) || ($tokenObj !== null),
                'token_masked'      => $hosp->getMaskedTokenApi(),
                'token_id'          => $tokenObj->id ?? null,
                'last_opd_date'     => $lastOpd->vstdate ?? null,
                'last_opd_sync'     => $lastOpd->updated_at ?? null,
                'last_ipd_date'     => $lastIpd->dchdate ?? null,
                'last_ipd_sync'     => $lastIpd->updated_at ?? null,
                'clinic_dep_total'  => (int) ($clinicStat->total ?? 0),
                'clinic_dep_mapped' => (int) ($clinicStat->mapped ?? 0),
                'clinic_dep_sync'   => $clinicStat->last_sync ?? null,
                'drug_total'        => (int) ($drugStat->total ?? 0),
                'drug_sync'         => $drugStat->last_sync ?? null,
                'lab_total'         => (int) ($labStat->total ?? 0),
                'lab_sync'          => $labStat->last_sync ?? null,
                'pttype_total'      => (int) ($pttypeStat->total ?? 0),
                'pttype_sync'       => $pttypeStat->last_sync ?? null,
                'doctor_total'      => (int) ($doctorStat->total ?? 0),
                'doctor_sync'       => $doctorStat->last_sync ?? null,
                'pending_task'      => Cache::get("agent_remote_task_{$hcode}"),
            ];
        }

        $settings = [
            'opd_cron'       => MainSetting::get('agent_opd_cron', '0 */2 * * *'),
            'ipd_cron'       => MainSetting::get('agent_ipd_cron', '0 */2 * * *'),
            'bed_cron'       => MainSetting::get('agent_bed_cron', '*/15 * * * *'),
            'sync_days_back' => MainSetting::get('agent_sync_days_back', 10),
        ];

        $queries = self::getActiveQueries();
        $queriesVersion = MainSetting::get('agent_queries_version', '2026.09.23.2');
        $ppIcd10List = self::getPpIcd10List();
        $globalSchedule = \App\Models\AgentSchedule::getForHospital('ALL');
        $schedules = \App\Models\AgentSchedule::orderBy('hospcode')->get();
        $latestAgentVersion = self::getLatestAgentVersion();

        $catalogService = app(\App\Services\AgentSqlCatalogService::class);
        $sqlCatalog = $catalogService->getCatalog($queries);
        $sqlContext = $catalogService->getContextData($ppIcd10List, MainSetting::get('opoh_hub_hospcode', '10703'));

        return view('admin.agents', compact('agentList', 'settings', 'queries', 'queriesVersion', 'ppIcd10List', 'globalSchedule', 'schedules', 'latestAgentVersion', 'sqlCatalog', 'sqlContext'));
    }

    /**
     * Get the latest Agent version (Single Source of Truth).
     * Automatically reads from agent/config/config.go so you only update version in 1 single place!
     */
    public static function getLatestAgentVersion(): string
    {
        $goConfigFile = base_path('agent/config/config.go');
        $fileVersion = null;

        if (file_exists($goConfigFile)) {
            $content = file_get_contents($goConfigFile);
            if (preg_match('/const\s+AppVersion\s*=\s*"([^"]+)"/', $content, $matches)) {
                $fileVersion = trim($matches[1]);
            }
        }

        if ($fileVersion) {
            MainSetting::set('agent_latest_version', $fileVersion);
            return $fileVersion;
        }

        return MainSetting::get('agent_latest_version', '1.0.3');
    }

    /**
     * Get active PP ICD-10 list (stored in main_settings as single source of truth).
     */
    public static function getPpIcd10List(): array
    {
        $setting = MainSetting::get('agent_lookup_icd10_pp');
        if ($setting) {
            $arr = json_decode($setting, true);
            if (is_array($arr) && count($arr) > 0) {
                return $arr;
            }
        }

        // Initialize with system defaults if not set yet
        $defaults = self::getDefaultPpIcd10List();
        MainSetting::set('agent_lookup_icd10_pp', json_encode($defaults));
        return $defaults;
    }

    /**
     * Return default PP ICD-10 codes list.
     */
    public static function getDefaultPpIcd10List(): array
    {
        $jsonPath = base_path('docs/lookup_icd10.json');
        if (file_exists($jsonPath)) {
            $raw = json_decode(file_get_contents($jsonPath), true);
            if (is_array($raw)) {
                return array_column($raw, 'icd10');
            }
        }

        return ['Z00', 'Z000', 'Z001', 'Z010', 'Z100', 'Z300', 'Z301', 'Z302', 'Z303', 'Z304', 'Z305', 'Z308', 'Z309'];
    }

    /**
     * Update PP ICD-10 lookup list in main_settings.
     */
    public function updatePpIcd10(Request $request)
    {
        $rawCodes = $request->input('codes', '');
        $tokens = preg_split('/[\r\n,;]+/', $rawCodes);
        $cleanCodes = [];
        foreach ($tokens as $t) {
            $code = strtoupper(trim($t));
            if (!empty($code) && !in_array($code, $cleanCodes)) {
                $cleanCodes[] = $code;
            }
        }

        if (empty($cleanCodes)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'กรุณาระบุรหัสโรค ICD-10 อย่างน้อย 1 รหัส',
            ], 422);
        }

        MainSetting::set('agent_lookup_icd10_pp', json_encode($cleanCodes));
        Cache::forget('agent_lookup_icd10_pp');

        return response()->json([
            'status'  => 'success',
            'count'   => count($cleanCodes),
            'codes'   => $cleanCodes,
            'message' => 'บันทึกรายการรหัสโรคกลุ่ม PP เรียบร้อยแล้ว (จำนวน ' . count($cleanCodes) . ' รหัส)',
        ]);
    }

    /**
     * Reset PP ICD-10 lookup list in main_settings to system default.
     */
    public function resetPpIcd10()
    {
        $defaults = self::getDefaultPpIcd10List();

        MainSetting::set('agent_lookup_icd10_pp', json_encode($defaults));
        Cache::forget('agent_lookup_icd10_pp');

        return response()->json([
            'status'  => 'success',
            'count'   => count($defaults),
            'codes'   => $defaults,
            'message' => 'คืนค่ารายการรหัสโรคกลุ่ม PP เป็นค่ามาตรฐานระบบเรียบร้อยแล้ว (จำนวน ' . count($defaults) . ' รหัส)',
        ]);
    }

    /**
     * Get active queries from DB with defaults.
     */
    public static function getActiveQueries(): array
    {
        $defaults = self::getDefaultQueries();
        return [
            'opd'       => MainSetting::get('agent_query_opd', $defaults['opd']),
            'ipd'       => MainSetting::get('agent_query_ipd', $defaults['ipd']),
            'refer'     => MainSetting::get('agent_query_refer', $defaults['refer']),
            'operation' => MainSetting::get('agent_query_operation', $defaults['operation']),
            'bed_total' => MainSetting::get('agent_query_bed_total', $defaults['bed_total']),
            'bed_dep'   => MainSetting::get('agent_query_bed_dep', $defaults['bed_dep']),
        ];
    }

    /**
     * Update dynamic SQL queries from Admin.
     */
    public function updateQueries(Request $request)
    {
        $request->validate([
            'query_opd'       => 'required|string',
            'query_ipd'       => 'required|string',
            'query_refer'     => 'nullable|string',
            'query_operation' => 'nullable|string',
            'query_bed_total' => 'required|string',
            'query_bed_dep'   => 'required|string',
        ]);

        $defaults = self::getDefaultQueries();

        MainSetting::set('agent_query_opd', $request->input('query_opd'));
        MainSetting::set('agent_query_ipd', $request->input('query_ipd'));
        MainSetting::set('agent_query_refer', $request->input('query_refer', $defaults['refer']));
        MainSetting::set('agent_query_operation', $request->input('query_operation', $defaults['operation']));
        MainSetting::set('agent_query_bed_total', $request->input('query_bed_total'));
        MainSetting::set('agent_query_bed_dep', $request->input('query_bed_dep'));

        $newVersion = 'v' . date('Ymd_His');
        MainSetting::set('agent_queries_version', $newVersion);

        return response()->json([
            'status'  => 'success',
            'version' => $newVersion,
            'message' => 'บันทึกคำสั่ง SQL ส่วนกลางเรียบร้อยแล้ว Agent ทุก รพ. จะดึงคำสั่งใหม่ไปใช้โดยอัตโนมัติ (Version: ' . $newVersion . ')',
        ]);
    }

    /**
     * Reset SQL queries to standard defaults.
     */
    public function resetQueries()
    {
        $defaults = self::getDefaultQueries();
        MainSetting::set('agent_query_opd', $defaults['opd']);
        MainSetting::set('agent_query_ipd', $defaults['ipd']);
        MainSetting::set('agent_query_refer', $defaults['refer']);
        MainSetting::set('agent_query_operation', $defaults['operation']);
        MainSetting::set('agent_query_bed_total', $defaults['bed_total']);
        MainSetting::set('agent_query_bed_dep', $defaults['bed_dep']);

        $newVersion = 'v' . date('Ymd_His') . '_default';
        MainSetting::set('agent_queries_version', $newVersion);

        return response()->json([
            'status'  => 'success',
            'version' => $newVersion,
            'queries' => $defaults,
            'message' => 'คืนค่าคำสั่ง SQL มาตรฐานเรียบร้อยแล้ว',
        ]);
    }

    /**
     * Return standard built-in SQL queries.
     */
    public static function getDefaultQueries(): array
    {
        return [
            'opd' => <<<'SQL'
SELECT 
	a.vstdate,
	COUNT(DISTINCT a.hn) AS hn_total,
	COUNT(a.vn) AS visit_total,
	SUM(CASE WHEN a.diagtype = 'OP' THEN 1 ELSE 0 END) AS visit_total_op,
	SUM(CASE WHEN a.diagtype = 'PP' THEN 1 ELSE 0 END) AS visit_total_pp,
	SUM(CASE WHEN a.endpoint = 'Y' THEN 1 ELSE 0 END) AS visit_endpoint,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.incup = 'Y' THEN 1 ELSE 0 END) AS visit_ucs_incup,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.inprov = 'Y' THEN 1 ELSE 0 END) AS visit_ucs_inprov,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.outprov = 'Y' THEN 1 ELSE 0 END) AS visit_ucs_outprov,
	SUM(CASE WHEN a.hipdata_code IN ('OFC') AND a.paidst NOT IN ('01','03') THEN 1 ELSE 0 END) AS visit_ofc,
	SUM(CASE WHEN a.hipdata_code IN ('BKK') AND a.paidst NOT IN ('01','03') THEN 1 ELSE 0 END) AS visit_bkk,
	SUM(CASE WHEN a.hipdata_code IN ('BMT') AND a.paidst NOT IN ('01','03') THEN 1 ELSE 0 END) AS visit_bmt,
	SUM(CASE WHEN a.hipdata_code IN ('SSS','SSI') AND a.paidst NOT IN ('01','03') THEN 1 ELSE 0 END) AS visit_sss,
	SUM(CASE WHEN a.hipdata_code IN ('LGO') AND a.paidst NOT IN ('01','03') THEN 1 ELSE 0 END) AS visit_lgo,
	SUM(CASE WHEN a.hipdata_code IN ('NRD','NRH','FWF') AND a.paidst NOT IN ('01','03') THEN 1 ELSE 0 END) AS visit_fss,
	SUM(CASE WHEN a.hipdata_code IN ('STP') AND a.paidst NOT IN ('01','03') THEN 1 ELSE 0 END) AS visit_stp,
	SUM(CASE WHEN (a.paidst IN ('01','03') OR a.hipdata_code IN ('A1','A9')) THEN 1 ELSE 0 END) AS visit_pay,
	COUNT(DISTINCT CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.healthmed = 'Y' THEN a.vn END) AS visit_ucs_healthmed,
	COUNT(DISTINCT CASE WHEN a.healthmed = 'Y' THEN a.vn END) AS visit_healthmed,
	COUNT(DISTINCT CASE WHEN a.dent = 'Y' THEN a.vn END) AS visit_dent,
	COUNT(DISTINCT CASE WHEN a.physic = 'Y' THEN a.vn END) AS visit_physic,
	COUNT(DISTINCT CASE WHEN a.anc = 'Y' THEN a.vn END) AS visit_anc,
	COUNT(DISTINCT CASE WHEN a.telehealth = 'Y' THEN a.vn END) AS visit_telehealth,
	COALESCE(ma_booking.cnt, 0) AS visit_moph_oapp_booking,
	COUNT(DISTINCT CASE WHEN a.moph_oapp = 'Y' THEN a.cid END) AS visit_moph_oapp,
	SUM(a.income) AS inc_total, 
	SUM(a.inc03) AS inc_lab_total, 
	SUM(a.inc12) AS inc_drug_total,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.incup = 'Y' THEN a.income ELSE 0 END) AS inc_ucs_incup,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.incup = 'Y' THEN a.inc03 ELSE 0 END) AS inc_lab_ucs_incup,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.incup = 'Y' THEN a.inc12 ELSE 0 END) AS inc_drug_ucs_incup,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.inprov = 'Y' THEN a.income ELSE 0 END) AS inc_ucs_inprov,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.inprov = 'Y' THEN a.inc03 ELSE 0 END) AS inc_lab_ucs_inprov,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.inprov = 'Y' THEN a.inc12 ELSE 0 END) AS inc_drug_ucs_inprov,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.outprov = 'Y' THEN a.income ELSE 0 END) AS inc_ucs_outprov,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.outprov = 'Y' THEN a.inc03 ELSE 0 END) AS inc_lab_ucs_outprov,
	SUM(CASE WHEN a.hipdata_code IN ('UCS','WEL','DIS') AND a.paidst NOT IN ('01','03') AND a.outprov = 'Y' THEN a.inc12 ELSE 0 END) AS inc_drug_ucs_outprov,
	SUM(CASE WHEN a.hipdata_code IN ('OFC') AND a.paidst NOT IN ('01','03') THEN a.income ELSE 0 END) AS inc_ofc,
	SUM(CASE WHEN a.hipdata_code IN ('OFC') AND a.paidst NOT IN ('01','03') THEN a.inc03 ELSE 0 END) AS inc_lab_ofc,
	SUM(CASE WHEN a.hipdata_code IN ('OFC') AND a.paidst NOT IN ('01','03') THEN a.inc12 ELSE 0 END) AS inc_drug_ofc,
	SUM(CASE WHEN a.hipdata_code IN ('BKK') AND a.paidst NOT IN ('01','03') THEN a.income ELSE 0 END) AS inc_bkk,
	SUM(CASE WHEN a.hipdata_code IN ('BKK') AND a.paidst NOT IN ('01','03') THEN a.inc03 ELSE 0 END) AS inc_lab_bkk,
	SUM(CASE WHEN a.hipdata_code IN ('BKK') AND a.paidst NOT IN ('01','03') THEN a.inc12 ELSE 0 END) AS inc_drug_bkk,
	SUM(CASE WHEN a.hipdata_code IN ('BMT') AND a.paidst NOT IN ('01','03') THEN a.income ELSE 0 END) AS inc_bmt,
	SUM(CASE WHEN a.hipdata_code IN ('BMT') AND a.paidst NOT IN ('01','03') THEN a.inc03 ELSE 0 END) AS inc_lab_bmt,
	SUM(CASE WHEN a.hipdata_code IN ('BMT') AND a.paidst NOT IN ('01','03') THEN a.inc12 ELSE 0 END) AS inc_drug_bmt,
	SUM(CASE WHEN a.hipdata_code IN ('SSS','SSI') AND a.paidst NOT IN ('01','03') THEN a.income ELSE 0 END) AS inc_sss,
	SUM(CASE WHEN a.hipdata_code IN ('SSS','SSI') AND a.paidst NOT IN ('01','03') THEN a.inc03 ELSE 0 END) AS inc_lab_sss,
	SUM(CASE WHEN a.hipdata_code IN ('SSS','SSI') AND a.paidst NOT IN ('01','03') THEN a.inc12 ELSE 0 END) AS inc_drug_sss,
	SUM(CASE WHEN a.hipdata_code IN ('LGO') AND a.paidst NOT IN ('01','03') THEN a.income ELSE 0 END) AS inc_lgo,
	SUM(CASE WHEN a.hipdata_code IN ('LGO') AND a.paidst NOT IN ('01','03') THEN a.inc03 ELSE 0 END) AS inc_lab_lgo,
	SUM(CASE WHEN a.hipdata_code IN ('LGO') AND a.paidst NOT IN ('01','03') THEN a.inc12 ELSE 0 END) AS inc_drug_lgo,
	SUM(CASE WHEN a.hipdata_code IN ('NRD','NRH','FWF') AND a.paidst NOT IN ('01','03') THEN a.income ELSE 0 END) AS inc_fss,
	SUM(CASE WHEN a.hipdata_code IN ('NRD','NRH','FWF') AND a.paidst NOT IN ('01','03') THEN a.inc03 ELSE 0 END) AS inc_lab_fss,
	SUM(CASE WHEN a.hipdata_code IN ('NRD','NRH','FWF') AND a.paidst NOT IN ('01','03') THEN a.inc12 ELSE 0 END) AS inc_drug_fss,
	SUM(CASE WHEN a.hipdata_code IN ('STP') AND a.paidst NOT IN ('01','03') THEN a.income ELSE 0 END) AS inc_stp,
	SUM(CASE WHEN a.hipdata_code IN ('STP') AND a.paidst NOT IN ('01','03') THEN a.inc03 ELSE 0 END) AS inc_lab_stp,
	SUM(CASE WHEN a.hipdata_code IN ('STP') AND a.paidst NOT IN ('01','03') THEN a.inc12 ELSE 0 END) AS inc_drug_stp,
	SUM(CASE WHEN (a.hipdata_code IN ('A1','A9') OR a.paidst IN ('01','03')) THEN a.income ELSE 0 END) AS inc_pay,
	SUM(CASE WHEN (a.hipdata_code IN ('A1','A9') OR a.paidst IN ('01','03')) THEN a.inc03 ELSE 0 END) AS inc_lab_pay,
	SUM(CASE WHEN (a.hipdata_code IN ('A1','A9') OR a.paidst IN ('01','03')) THEN a.inc12 ELSE 0 END) AS inc_drug_pay
FROM (
	SELECT 
		ov.vstdate, ov.vn, ov.hn, v.cid,
		IF(v.pdx IN ({{PP_ICD10_LIST}}) OR v.pdx LIKE 'Z%', 'PP', 'OP') AS diagtype,
		p.hipdata_code, p.paidst,
		COALESCE(v.income, 0) AS income,
		COALESCE(v.inc03, 0) AS inc03,
		COALESCE(v.inc12, 0) AS inc12,
		IF(vp.is_ep = 'Y', 'Y', '') AS endpoint,
		COALESCE(vp.is_incup, '') AS incup,
		COALESCE(vp.is_inprov, '') AS inprov,
		COALESCE(vp.is_outprov, '') AS outprov,
		IF(dt.vn IS NOT NULL, 'Y', '') AS dent,
		IF(pl.vn IS NOT NULL, 'Y', '') AS physic,
		IF(hm.vn IS NOT NULL, 'Y', '') AS healthmed,
		IF(anc.vn IS NOT NULL, 'Y', '') AS anc,
		IF(oi.ovstist = '08', 'Y', '') AS telehealth,
		IF(ma.cid IS NOT NULL, 'Y', '') AS moph_oapp
	FROM ovst ov
	LEFT JOIN vn_stat v ON v.vn = ov.vn
	LEFT JOIN pttype p ON p.pttype = ov.pttype
	LEFT JOIN ovstist oi ON oi.ovstist = ov.ovstist
	LEFT JOIN (
		SELECT vp.vn,
			MAX(CASE WHEN vp.hospmain = '{{HOSPCODE}}' THEN 'Y' END) AS is_incup,
			MAX(CASE WHEN vp.hospmain != '{{HOSPCODE}}' AND vp.hospmain IN ({{PROVINCE_HOSPCODES}}) THEN 'Y' END) AS is_inprov,
			MAX(CASE WHEN vp.hospmain NOT IN ({{PROVINCE_HOSPCODES}}) THEN 'Y' END) AS is_outprov,
			MAX(CASE WHEN vp.auth_code LIKE 'EP%' THEN 'Y' END) AS is_ep
		FROM visit_pttype vp
		JOIN ovst ov_sub ON ov_sub.vn = vp.vn
		WHERE ov_sub.vstdate BETWEEN ? AND ?
		GROUP BY vp.vn
	) vp ON vp.vn = ov.vn
	LEFT JOIN (
		SELECT DISTINCT dt.vn 
		FROM dtmain dt 
		JOIN ovst ov_dt ON ov_dt.vn = dt.vn 
		WHERE ov_dt.vstdate BETWEEN ? AND ?
	) dt ON dt.vn = ov.vn
	LEFT JOIN (
		SELECT DISTINCT pl.vn 
		FROM physic_list pl 
		JOIN ovst ov_pl ON ov_pl.vn = pl.vn 
		WHERE ov_pl.vstdate BETWEEN ? AND ?
	) pl ON pl.vn = ov.vn
	LEFT JOIN (
		SELECT DISTINCT hm.vn 
		FROM health_med_service hm 
		JOIN ovst ov_hm ON ov_hm.vn = hm.vn 
		WHERE ov_hm.vstdate BETWEEN ? AND ?
	) hm ON hm.vn = ov.vn
	LEFT JOIN (
		SELECT DISTINCT anc.vn 
		FROM person_anc_service anc 
		JOIN ovst ov_anc ON ov_anc.vn = anc.vn 
		WHERE ov_anc.vstdate BETWEEN ? AND ?
	) anc ON anc.vn = ov.vn
	LEFT JOIN (
		SELECT DISTINCT cid, appointment_date
		FROM moph_appointment_list
		WHERE appointment_date BETWEEN ? AND ?
	) ma ON ma.cid = v.cid AND ma.appointment_date = ov.vstdate
	WHERE ov.vstdate BETWEEN ? AND ?
) a
LEFT JOIN (
	SELECT appointment_date as d, COUNT(DISTINCT cid) as cnt
	FROM moph_appointment_list
	WHERE appointment_date BETWEEN ? AND ?
	GROUP BY appointment_date
) ma_booking ON ma_booking.d = a.vstdate
GROUP BY a.vstdate
ORDER BY a.vstdate
SQL,

            'ipd' => <<<'SQL'
SELECT 
	dchdate,
	COUNT(DISTINCT an) AS an_total,
	COALESCE(SUM(admdate), 0) AS admdate,
	ROUND((COALESCE(SUM(a.admdate), 0) * 100) / (? * CASE 
		WHEN YEAR(a.dchdate) = YEAR(CURDATE()) AND MONTH(a.dchdate) = MONTH(CURDATE()) THEN DAY(CURDATE()) 
		ELSE DAY(LAST_DAY(a.dchdate)) 
	END), 2) AS bed_occupancy,
	ROUND((COALESCE(SUM(a.admdate), 0) / CASE 
		WHEN YEAR(a.dchdate) = YEAR(CURDATE()) AND MONTH(a.dchdate) = MONTH(CURDATE()) THEN DAY(CURDATE()) 
		ELSE DAY(LAST_DAY(a.dchdate)) 
	END), 2) AS active_bed,
	ROUND(COALESCE(SUM(adjrw), 0) / COUNT(DISTINCT an), 2) AS cmi,
	ROUND(COALESCE(SUM(adjrw), 0), 5) AS adjrw,
	COALESCE(SUM(income), 0) AS inc_total,
	COALESCE(SUM(inc03), 0) AS inc_lab_total,
	COALESCE(SUM(inc12), 0) AS inc_drug_total
FROM (
	SELECT a.dchdate, a.an, a.admdate, i.adjrw, a.income, a.inc03, a.inc12
	FROM ipt i
	LEFT JOIN an_stat a ON a.an = i.an
	LEFT JOIN pttype p ON p.pttype = a.pttype
	WHERE a.dchdate BETWEEN ? AND ?
	  AND a.pdx NOT IN ('Z290', 'Z208')
	GROUP BY a.an
) AS a
GROUP BY dchdate
ORDER BY dchdate
SQL,

            'bed_total' => <<<'SQL'
SELECT 
	COALESCE((SELECT SUM(bed_count) FROM ward WHERE ward_active = 'Y'), ?) AS bed_qty,
	COALESCE(COUNT(DISTINCT b.bedno), 0) AS bed_use
FROM ipt i 
INNER JOIN iptadm ia ON ia.an = i.an
LEFT JOIN bedno b ON b.bedno = ia.bedno
WHERE i.confirm_discharge = 'N' 
  AND (b.export_code IS NOT NULL AND b.export_code <> '')
SQL,

            'bed_dep' => <<<'SQL'
SELECT 
	IFNULL(b.export_code, 0) AS bed_code,
	IFNULL(COUNT(DISTINCT b.bedno), 0) AS bed_qty,
	IFNULL(b1.bed_use, 0) AS bed_use
FROM bedno b
LEFT JOIN (
	SELECT b.export_code, COUNT(DISTINCT b.bedno) AS bed_use
	FROM ipt i
	INNER JOIN iptadm ia ON ia.an = i.an
	LEFT JOIN bedno b ON b.bedno = ia.bedno
	WHERE b.export_code IS NOT NULL 
	  AND b.export_code <> ''
	  AND i.confirm_discharge = 'N'
	GROUP BY b.export_code
) b1 ON b1.export_code = b.export_code
WHERE b.export_code IS NOT NULL 
  AND b.export_code <> ''
GROUP BY b.export_code 
ORDER BY b.export_code
SQL,

            'refer' => <<<'SQL'
SELECT 
	ov.vstdate,
	COUNT(DISTINCT CASE WHEN r_out.referout_inprov = 'Y' THEN ov.vn END) AS visit_referout_inprov,
	COUNT(DISTINCT CASE WHEN r_out.referout_outprov = 'Y' THEN ov.vn END) AS visit_referout_outprov,
	COUNT(DISTINCT CASE WHEN r_out_ipd.referout_inprov_ipd = 'Y' THEN ip.an END) AS visit_referout_inprov_ipd,
	COUNT(DISTINCT CASE WHEN r_out_ipd.referout_outprov_ipd = 'Y' THEN ip.an END) AS visit_referout_outprov_ipd,
	COUNT(DISTINCT CASE WHEN r_in.inprov = 'Y' AND ip.vn IS NULL THEN ov.vn END) AS visit_referin_inprov,
	COUNT(DISTINCT CASE WHEN r_in.outprov = 'Y' AND ip.vn IS NULL THEN ov.vn END) AS visit_referin_outprov,
	COUNT(DISTINCT CASE WHEN r_in.inprov = 'Y' AND ip.vn IS NOT NULL THEN ov.vn END) AS visit_referin_inprov_ipd,
	COUNT(DISTINCT CASE WHEN r_in.outprov = 'Y' AND ip.vn IS NOT NULL THEN ov.vn END) AS visit_referin_outprov_ipd,
	COALESCE(rb.visit_referback_inprov, 0) AS visit_referback_inprov,
	COALESCE(rb.visit_referback_outprov, 0) AS visit_referback_outprov
FROM ovst ov
LEFT JOIN ipt ip ON ip.vn = ov.vn
LEFT JOIN (
	SELECT vn,
		MAX(CASE WHEN refer_hospcode IN ({{PROVINCE_HOSPCODES}}) THEN 'Y' END) AS referout_inprov,
		MAX(CASE WHEN refer_hospcode NOT IN ({{PROVINCE_HOSPCODES}}) THEN 'Y' END) AS referout_outprov
	FROM referout
	GROUP BY vn
) r_out ON r_out.vn = ov.vn
LEFT JOIN (
	SELECT vn,
		MAX(CASE WHEN refer_hospcode IN ({{PROVINCE_HOSPCODES}}) THEN 'Y' END) AS referout_inprov_ipd,
		MAX(CASE WHEN refer_hospcode NOT IN ({{PROVINCE_HOSPCODES}}) THEN 'Y' END) AS referout_outprov_ipd
	FROM referout
	GROUP BY vn
) r_out_ipd ON r_out_ipd.vn = ip.an
LEFT JOIN (
	SELECT vn,
		MAX(CASE WHEN refer_hospcode IN ({{PROVINCE_HOSPCODES}}) THEN 'Y' END) AS inprov,
		MAX(CASE WHEN refer_hospcode NOT IN ({{PROVINCE_HOSPCODES}}) THEN 'Y' END) AS outprov
	FROM referin
	GROUP BY vn
) r_in ON r_in.vn = ov.vn
LEFT JOIN (
	SELECT DATE(reply_date_time) as d,
		COUNT(DISTINCT CASE WHEN lh.chwpart = (SELECT chwpart FROM opdconfig LIMIT 1) THEN vn END) as visit_referback_inprov,
		COUNT(DISTINCT CASE WHEN lh.chwpart != (SELECT chwpart FROM opdconfig LIMIT 1) THEN vn END) as visit_referback_outprov
	FROM refer_reply rr
	LEFT JOIN hospcode lh ON lh.hospcode = rr.dest_hospcode
	WHERE DATE(reply_date_time) BETWEEN ? AND ?
	GROUP BY DATE(reply_date_time)
) rb ON rb.d = ov.vstdate
WHERE ov.vstdate BETWEEN ? AND ?
GROUP BY ov.vstdate
ORDER BY ov.vstdate
SQL,

            'operation' => <<<'SQL'
SELECT 
	o.request_date AS vstdate,
	COUNT(DISTINCT o.operation_id) AS visit_operation
FROM operation_list o
WHERE o.request_date BETWEEN ? AND ?
GROUP BY o.request_date
ORDER BY o.request_date
SQL,
        ];
    }

    /**
     * Dispatch remote sync task to one or all hospital agents.
     */
    public function dispatchRemoteSync(Request $request)
    {
        $request->validate([
            'targets'    => 'nullable|array',
            'targets.*'  => 'string',
            'target'     => 'nullable|string',
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date'   => 'nullable|date_format:Y-m-d',
            'modules'    => 'nullable|array',
            'modules.*'  => 'string|in:opd,ipd,refer,operation,bed,opoh,waiting,master_department,master_drugitems,master_labitems,master_pttype,master_doctor',
            'ranges'     => 'nullable|array',
        ]);

        $targets = $request->input('targets', []);
        if (empty($targets) && $request->filled('target')) {
            $t = $request->input('target');
            if ($t === 'all') {
                $targets = Hospital::where('hospcode', '!=', '00025')
                    ->where('name', 'not like', '%สาธารณสุข%')
                    ->pluck('hospcode')->filter()->toArray();
            } else {
                $targets = [$t];
            }
        }

        // Exclude 00025 or any สสจ
        $targets = array_values(array_filter($targets, function ($code) {
            return $code !== '00025' && !str_starts_with($code, '00');
        }));

        if (empty($targets)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'กรุณาเลือกโรงพยาบาลเป้าหมายอย่างน้อย 1 แห่ง',
            ], 422);
        }

        $modules = $request->input('modules', []);
        if (empty($modules)) {
            $modules = ['opd', 'ipd', 'refer', 'operation', 'bed', 'waiting'];
        }

        $ranges = $request->input('ranges', []);
        $moduleRanges = [];
        $allStartDates = [];
        $allEndDates = [];

        $noDateModules = ['bed', 'master_department', 'master_drugitems', 'master_labitems', 'master_pttype', 'master_doctor'];
        foreach ($modules as $mod) {
            if (in_array($mod, $noDateModules, true)) continue;
            if (!empty($ranges[$mod]['start_date']) && !empty($ranges[$mod]['end_date'])) {
                $sDate = $ranges[$mod]['start_date'];
                $eDate = $ranges[$mod]['end_date'];
                $moduleRanges[$mod] = [
                    'start_date' => $sDate,
                    'end_date'   => $eDate,
                ];
                $allStartDates[] = $sDate;
                $allEndDates[] = $eDate;
            }
        }

        $startDate = !empty($allStartDates) ? min($allStartDates) : ($request->input('start_date') ?: now()->subDays(7)->format('Y-m-d'));
        $endDate   = !empty($allEndDates)   ? max($allEndDates)   : ($request->input('end_date') ?: now()->format('Y-m-d'));
        $taskId = 'task_' . time() . '_' . substr(md5(uniqid()), 0, 6);

        $taskPayload = [
            'task_id'       => $taskId,
            'action'        => 'sync_range',
            'start_date'    => $startDate,
            'end_date'      => $endDate,
            'modules'       => $modules,
            'module_ranges' => $moduleRanges,
            'created_at'    => now()->toDateTimeString(),
        ];

        $dispatchedHospcodes = [];
        foreach ($targets as $hcode) {
            Cache::put("agent_remote_task_{$hcode}", $taskPayload, 3600);
            $dispatchedHospcodes[] = $hcode;
        }

        // When syncing OPOH range, clean up old records for target hospitals in that range so ghost/all-dialysis records are removed
        if (in_array('opoh', $modules)) {
            $opohStart = $moduleRanges['opoh']['start_date'] ?? $startDate;
            $opohEnd   = $moduleRanges['opoh']['end_date'] ?? $endDate;
            \App\Models\OpohOpdService::whereIn('hospcode', $targets)
                ->whereBetween('vstdate', [$opohStart, $opohEnd])
                ->delete();
            \App\Models\OpohOpdDiagnosis::whereIn('hospcode', $targets)
                ->whereBetween('vstdate', [$opohStart, $opohEnd])
                ->delete();
            \App\Models\OpohIpdService::whereIn('hospcode', $targets)
                ->whereBetween('dchdate', [$opohStart, $opohEnd])
                ->delete();
            \App\Models\OpohIpdDiagnosis::whereIn('hospcode', $targets)
                ->whereBetween('dchdate', [$opohStart, $opohEnd])
                ->delete();
            \App\Models\OpohOperationService::whereIn('hospcode', $targets)
                ->whereBetween('operation_date', [$opohStart, $opohEnd])
                ->delete();
            if (Schema::hasTable('opoh_ipd_doctor_rounds')) {
                DB::table('opoh_ipd_doctor_rounds')
                    ->whereIn('hospcode', $targets)
                    ->whereBetween('round_date', [$opohStart, $opohEnd])
                    ->delete();
            }
        }

        return response()->json([
            'status'     => 'success',
            'task_id'    => $taskId,
            'message'    => 'ส่งคำสั่งดึงข้อมูลย้อนหลังไปยัง ' . count($dispatchedHospcodes) . ' โรงพยาบาลเรียบร้อยแล้ว Agent จะเริ่มทำงานในรอบถัดไปทันที',
            'hospcodes'  => $dispatchedHospcodes,
        ]);
    }

    /**
     * Issue/Reset Sanctum token for hospital.
     */
    public function issueToken(Request $request, $hcode)
    {
        $hospital = Hospital::where('hospcode', $hcode)->firstOrFail();
        
        // Delete old tokens
        $hospital->tokens()->delete();

        // Create new token
        $token = $hospital->createToken("{$hcode}-ingest", ['ingest'])->plainTextToken;

        // Save encrypted token into hospital record for admin reveal/copy with audit trail
        $hospital->update(['token_api' => $token]);

        $admin = auth()->user();
        \Illuminate\Support\Facades\Log::info('[Security Audit] Admin issued new Hospital API Token', [
            'admin_id'    => $admin?->id,
            'admin_name'  => $admin?->name,
            'admin_email' => $admin?->email,
            'hospcode'    => $hcode,
            'ip'          => $request->ip(),
        ]);

        return response()->json([
            'status'       => 'success',
            'message'      => 'สร้าง Token ใหม่สำหรับ รพ. ' . ($hospital->name ?? $hcode) . ' เรียบร้อยแล้ว',
            'token'        => $token,
            'token_masked' => $hospital->getMaskedTokenApi(),
        ]);
    }

    /**
     * Reveal decrypted API Token for admin with audit log (never exposed in initial HTML).
     */
    public function revealToken(Request $request, $hcode)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'คุณไม่มีสิทธิ์ดู API Token',
            ], 403);
        }

        $hospital = Hospital::where('hospcode', $hcode)->firstOrFail();
        $plainToken = $hospital->getDecryptedTokenApi();

        if (!$plainToken) {
            return response()->json([
                'status'  => 'empty',
                'message' => 'โรงพยาบาลนี้ยังไม่มี API Token กรุณาออก Token ใหม่',
            ], 404);
        }

        $action = $request->input('action') === 'copy' ? 'COPY' : 'REVEAL';
        $admin = auth()->user();

        \Illuminate\Support\Facades\Log::info("[Security Audit] Admin {$action} Hospital API Token", [
            'admin_id'    => $admin?->id,
            'admin_name'  => $admin?->name,
            'admin_email' => $admin?->email,
            'hospcode'    => $hospital->hospcode,
            'ip'          => $request->ip(),
            'user_agent'  => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json([
            'status'       => 'success',
            'token'        => $plainToken,
            'token_masked' => $hospital->getMaskedTokenApi(),
        ]);
    }

    /**
     * Update Agent recurring schedule policy (Global or hospital override).
     */
    public function updateSchedule(Request $request)
    {
        $request->validate([
            'hospcode'           => 'nullable|string',
            'interval_hours'     => 'required|integer|min:1|max:24',
            'start_minute'       => 'required|integer|min:0|max:59',
            'opd_days_back'      => 'required|integer|min:1|max:365',
            'ipd_days_back'      => 'required|integer|min:1|max:365',
            'bed_interval_mins'  => 'required|integer|min:1|max:1440',
            'master_sync_hour'   => 'nullable|integer|min:0|max:23',
            'master_sync_minute' => 'nullable|integer|min:0|max:59',
        ]);

        $hospcode = $request->input('hospcode', 'ALL') ?: 'ALL';

        $payload = [
            'interval_hours'    => (int)$request->input('interval_hours', 1),
            'start_minute'      => (int)$request->input('start_minute', 10),
            'opd_days_back'     => (int)$request->input('opd_days_back', 5),
            'ipd_days_back'     => (int)$request->input('ipd_days_back', 30),
            'bed_interval_mins' => (int)$request->input('bed_interval_mins', 15),
            'is_active'         => $request->boolean('is_active', false),
        ];

        if (Schema::hasColumn('agent_schedules', 'master_sync_hour')) {
            $payload['master_sync_hour'] = (int)$request->input('master_sync_hour', 2);
            $payload['master_sync_minute'] = (int)$request->input('master_sync_minute', 0);
            $payload['master_sync_active'] = $request->boolean('master_sync_active', false);
        }

        \App\Models\AgentSchedule::updateOrCreate(['hospcode' => $hospcode], $payload);

        return response()->json([
            'status'  => 'success',
            'message' => 'บันทึกการตั้งค่ารอบเวลาส่งข้อมูลอัตโนมัติ (Schedule) เรียบร้อยแล้ว Agent ทุกตัวจะอัปเดตตามคำสั่งนี้ทันที',
        ]);
    }

    /**
     * Dispatch remote auto-update task to one or all hospital agents.
     */
    public function dispatchRemoteUpdate(Request $request)
    {
        $request->validate([
            'target' => 'required|string', // 'all' or specific hcode
        ]);

        $target = $request->input('target');
        $taskId = 'update_task_' . time() . '_' . substr(md5(uniqid()), 0, 6);
        $downloadUrl = url('/api/agent/download-latest');

        $latestVersion = self::getLatestAgentVersion();
        $exePath = base_path('agent/AOPOD-Agent.exe');
        if (!file_exists($exePath)) {
            $exePath = base_path('agent/aopod-agent.exe');
        }
        $sha256 = file_exists($exePath) ? hash_file('sha256', $exePath) : null;

        $taskPayload = [
            'task_id'      => $taskId,
            'action'       => 'update_client',
            'download_url' => $downloadUrl,
            'version'      => $latestVersion,
            'sha256'       => $sha256,
            'created_at'   => now()->toDateTimeString(),
        ];

        $dispatchedHospcodes = [];
        if ($target === 'all') {
            $hospcodes = Hospital::pluck('hospcode')->filter()->toArray();
            foreach ($hospcodes as $hcode) {
                Cache::put("agent_remote_task_{$hcode}", $taskPayload, 3600);
                $dispatchedHospcodes[] = $hcode;
            }
        } else {
            Cache::put("agent_remote_task_{$target}", $taskPayload, 3600);
            $dispatchedHospcodes[] = $target;
        }

        return response()->json([
            'status'     => 'success',
            'task_id'    => $taskId,
            'message'    => 'ส่งคำสั่งอัปเดต Agent ไปยัง ' . count($dispatchedHospcodes) . ' โรงพยาบาลเรียบร้อยแล้ว Agent ที่ออนไลน์อยู่จะดาวน์โหลดเวอร์ชั่นใหม่และรีสตาร์ทอัตโนมัติภายใน 1 นาที',
            'hospcodes'  => $dispatchedHospcodes,
        ]);
    }

    /**
     * Download AOPOD-Agent.exe binary.
     */
    public function downloadExe()
    {
        $exePath = base_path('agent/AOPOD-Agent.exe');
        if (!file_exists($exePath)) {
            $exePath = base_path('agent/aopod-agent.exe');
        }

        if (!file_exists($exePath)) {
            return back()->with('error', 'ไม่พบไฟล์ AOPOD-Agent.exe บนเซิร์ฟเวอร์ กรุณาทำการคอมไพล์ก่อน');
        }

        $sha256 = hash_file('sha256', $exePath);

        return response()->download($exePath, 'AOPOD-Agent.exe', [
            'Content-Type'   => 'application/octet-stream',
            'Cache-Control'  => 'no-cache, no-store, must-revalidate',
            'X-AOPOD-SHA256' => $sha256,
        ]);
    }

    /**
     * Get live status, last error, and sync history logs for a hospital agent.
     */
    public function getAgentStatusLogs($hcode)
    {
        $hospital = Hospital::where('hospcode', $hcode)->first();
        if (!$hospital) {
            return response()->json(['status' => 'error', 'message' => 'Hospital not found'], 404);
        }

        $heartbeat = Cache::get("agent_heartbeat_{$hcode}");
        $lastError = Cache::get("agent_last_error_{$hcode}");
        if (!$lastError && !empty($heartbeat['last_error'])) {
            $lastError = [
                'error'     => $heartbeat['last_error'],
                'timestamp' => $heartbeat['updated_at'] ?? now()->toDateTimeString(),
            ];
        }

        $recentLogs = Cache::get("agent_log_history_{$hcode}") ?? ($heartbeat['recent_logs'] ?? []);

        $lastOpd = Opd::where('hospcode', $hcode)->orderBy('vstdate', 'desc')->first(['vstdate', 'updated_at']);
        $lastIpd = Ipd::where('hospcode', $hcode)->orderBy('dchdate', 'desc')->first(['dchdate', 'updated_at']);
        $lastOp = DB::table('operation')->where('hospcode', $hcode)->orderBy('vstdate', 'desc')->first(['vstdate', 'updated_at']);
        $lastRefer = Schema::hasTable('refer') ? DB::table('refer')->where('hospcode', $hcode)->orderBy('vstdate', 'desc')->first(['vstdate', 'updated_at']) : null;
        $lastWaiting = Schema::hasTable('opd_waiting_time') ? DB::table('opd_waiting_time')->where('hospcode', $hcode)->orderBy('vstdate', 'desc')->first(['vstdate', 'updated_at']) : null;
        $lastBed = Schema::hasTable('ipd_bed_dep') ? DB::table('ipd_bed_dep')->where('hospcode', $hcode)->orderBy('updated_at', 'desc')->first(['updated_at']) : null;
        $lastOpoh = Schema::hasTable('opoh_opd_service') ? DB::table('opoh_opd_service')->where('hospcode', $hcode)->orderBy('vstdate', 'desc')->first(['vstdate', 'updated_at']) : null;
        $deptTable = Schema::hasTable('master_department') ? 'master_department' : 'clinic_department';
        $countMaster = function (string $table) use ($hcode) {
            if (!Schema::hasTable($table)) {
                return null;
            }
            $q = DB::table($table)->where('hospcode', $hcode);
            if (Schema::hasColumn($table, 'is_active')) {
                $q->where('is_active', 'Y');
            }
            return $q->selectRaw('COUNT(*) AS total, MAX(updated_at) AS last_sync')->first();
        };

        $clinicStat = $countMaster($deptTable);
        $drugStat   = $countMaster('master_drugitems');
        $labStat    = $countMaster('master_labitems');
        $pttypeStat = $countMaster('master_pttype');
        $doctorStat = $countMaster('master_doctor');

        $isOnline = false;
        if ($heartbeat && !empty($heartbeat['updated_at'])) {
            $isOnline = (time() - strtotime($heartbeat['updated_at'])) < 150;
        }

        return response()->json([
            'status'      => 'success',
            'hcode'       => $hcode,
            'name'        => $hospital->name ?? $hospital->hospname ?? $hcode,
            'is_online'   => $isOnline,
            'heartbeat'   => $heartbeat,
            'last_error'  => $lastError,
            'recent_logs' => $recentLogs,
            'sync_info'   => [
                'opd_date'     => $lastOpd?->vstdate ? \Carbon\Carbon::parse($lastOpd->vstdate)->format('Y-m-d') : null,
                'opd_sync'     => $lastOpd?->updated_at ? \Carbon\Carbon::parse($lastOpd->updated_at)->format('Y-m-d H:i:s') : null,
                'ipd_date'     => $lastIpd?->dchdate ? \Carbon\Carbon::parse($lastIpd->dchdate)->format('Y-m-d') : null,
                'ipd_sync'     => $lastIpd?->updated_at ? \Carbon\Carbon::parse($lastIpd->updated_at)->format('Y-m-d H:i:s') : null,
                'op_date'      => $lastOp?->vstdate ? \Carbon\Carbon::parse($lastOp->vstdate)->format('Y-m-d') : null,
                'op_sync'      => $lastOp?->updated_at ? \Carbon\Carbon::parse($lastOp->updated_at)->format('Y-m-d H:i:s') : null,
                'refer_date'   => $lastRefer?->vstdate ? \Carbon\Carbon::parse($lastRefer->vstdate)->format('Y-m-d') : null,
                'waiting_date' => $lastWaiting?->vstdate ? \Carbon\Carbon::parse($lastWaiting->vstdate)->format('Y-m-d') : null,
                'bed_sync'     => $lastBed?->updated_at ? \Carbon\Carbon::parse($lastBed->updated_at)->format('Y-m-d H:i:s') : null,
                'opoh_date'    => $lastOpoh?->vstdate ? \Carbon\Carbon::parse($lastOpoh->vstdate)->format('Y-m-d') : null,
                'clinic_total' => (int) ($clinicStat->total ?? 0),
                'clinic_sync'  => $clinicStat?->last_sync ? \Carbon\Carbon::parse($clinicStat->last_sync)->format('Y-m-d H:i:s') : null,
                'drug_total'   => (int) ($drugStat->total ?? 0),
                'lab_total'    => (int) ($labStat->total ?? 0),
                'pttype_total' => (int) ($pttypeStat->total ?? 0),
                'doctor_total' => (int) ($doctorStat->total ?? 0),
            ],
            'pending_task' => Cache::get("agent_remote_task_{$hcode}"),
        ]);
    }

    /**
     * Clear the cached last error for a hospital agent.
     */
    public function clearAgentError($hcode)
    {
        Cache::forget("agent_last_error_{$hcode}");
        
        $heartbeat = Cache::get("agent_heartbeat_{$hcode}");
        if ($heartbeat && isset($heartbeat['last_error'])) {
            $heartbeat['last_error'] = '';
            Cache::put("agent_heartbeat_{$hcode}", $heartbeat, 150);
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'ล้างประวัติข้อผิดพลาดเรียบร้อยแล้ว',
        ]);
    }

    /**
     * คืนรายการคำสั่ง SQL ทั้งหมดของระบบพร้อมตัวแปรสำหรับแทนค่าส่งให้ รพ. รันใน Navicat
     */
    public function sqlCatalog()
    {
        $catalogService = app(\App\Services\AgentSqlCatalogService::class);
        $queries = self::getActiveQueries();
        $ppIcd10List = self::getPpIcd10List();

        return response()->json([
            'status'  => 'success',
            'catalog' => $catalogService->getCatalog($queries),
            'context' => $catalogService->getContextData($ppIcd10List, MainSetting::get('opoh_hub_hospcode', '10703')),
        ]);
    }

    /**
     * ส่งคำสั่ง SQL แบบอ่านอย่างเดียวไปรันสดผ่าน Agent ของ รพ. แล้วคืนผลลัพธ์รูปแบบตารางสไตล์ Navicat
     * รองรับทั้ง template_id (สร้าง SQL ฝั่งเซิร์ฟเวอร์โดยไม่ต้องส่ง raw SQL ผ่าน Cloudflare WAF) และ sql แบบกำหนดเอง
     */
    public function sqlPreview(Request $request)
    {
        $request->validate([
            'hospcode'    => 'required|string|max:20',
            'template_id' => 'nullable|string|max:100|required_without:sql',
            'sql'         => 'nullable|string|max:200000|required_without:template_id',
            'start_date'  => 'nullable|date_format:Y-m-d',
            'end_date'    => 'nullable|date_format:Y-m-d',
            'bed_qty'     => 'nullable|integer|min:1|max:10000',
            'max_rows'    => 'nullable|integer|min:1|max:2000',
        ]);

        $hospcode = trim($request->input('hospcode'));
        $hospital = Hospital::where('hospcode', $hospcode)->first();
        if (!$hospital) {
            return response()->json([
                'status'  => 'error',
                'message' => 'ไม่พบรหัสโรงพยาบาลที่เลือก',
            ], 404);
        }

        $maxRows = (int) $request->input('max_rows', 500);
        $templateId = trim((string) $request->input('template_id', ''));
        $rawSql = (string) $request->input('sql', '');

        $catalogService = app(\App\Services\AgentSqlCatalogService::class);
        if ($templateId !== '' && trim($rawSql) === '') {
            $startDate = (string) ($request->input('start_date') ?: now()->subDays(7)->format('Y-m-d'));
            $endDate = (string) ($request->input('end_date') ?: now()->format('Y-m-d'));
            $bedQty = $request->filled('bed_qty') ? (int) $request->input('bed_qty') : null;

            $resolved = $catalogService->resolveTemplateSql(
                self::getActiveQueries(),
                $templateId,
                $hospcode,
                $startDate,
                $endDate,
                $bedQty,
                self::getPpIcd10List(),
                MainSetting::get('opoh_hub_hospcode', '10703')
            );
            if (!$resolved['ok']) {
                return response()->json([
                    'status'  => 'error',
                    'message' => $resolved['error'],
                ], $resolved['status'] ?? 422);
            }
            $sql = $resolved['sql'];
        } else {
            $sql = $rawSql;
        }

        $check = $catalogService->validateReadOnlySql($sql);
        if (!$check['ok']) {
            return response()->json([
                'status'  => 'error',
                'message' => $check['error'],
            ], 422);
        }

        $heartbeat = Cache::get("agent_heartbeat_{$hospcode}");
        $isOnline = $heartbeat && !empty($heartbeat['updated_at']) && (time() - strtotime($heartbeat['updated_at'])) < 150;
        if (!$isOnline) {
            return response()->json([
                'status'  => 'error',
                'message' => "Agent ของ {$hospital->name} ({$hospcode}) ยังไม่ได้เชื่อมต่อ (ออฟไลน์) สามารถกด 'คัดลอก Navicat' เพื่อส่งให้ รพ. รันเองแทนได้",
            ], 409);
        }

        $agentVersion = trim((string) ($heartbeat['version'] ?? ''));
        if ($agentVersion !== '' && version_compare($agentVersion, '1.1.18', '<')) {
            return response()->json([
                'status'  => 'error',
                'message' => "Agent ของ {$hospital->name} ({$hospcode}) เป็นเวอร์ชัน v{$agentVersion} ซึ่งยังไม่รองรับการรัน SQL จากส่วนกลาง กรุณาอัปเดตเป็น v1.1.18 ขึ้นไปก่อน (หรือกด 'คัดลอก Navicat' แทน)",
            ], 409);
        }

        // Prevent PHP timeout during Zero-Port long-poll wait
        if (function_exists('set_time_limit')) {
            @set_time_limit(60);
        }

        $res = $catalogService->executeOnAgent($hospcode, $check['sql'], $maxRows, 30);

        \Illuminate\Support\Facades\Log::info('[Security Audit] Admin executed SQL preview', [
            'admin_id'    => auth()->id(),
            'admin_email' => auth()->user()?->email,
            'hospcode'    => $hospcode,
            'template_id' => $templateId !== '' ? $templateId : null,
            'max_rows'    => $maxRows,
            'success'     => !empty($res['success']),
            'ip'          => $request->ip(),
            'sql'         => mb_substr($check['sql'], 0, 2000),
        ]);

        if (!$res['success']) {
            return response()->json([
                'status'  => 'error',
                'message' => $res['message'],
            ], 502);
        }

        return response()->json([
            'status'   => 'success',
            'hospcode' => $hospcode,
            'hospital' => $hospital->name ?? $hospcode,
            'result'   => $res['data'],
        ]);
    }
}
