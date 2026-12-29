<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AemrAccessLog;
use App\Models\Hospital;
use App\Services\AemrService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class AemrWebController extends Controller
{
    protected AemrService $aemrService;

    public function __construct(AemrService $aemrService)
    {
        $this->aemrService = $aemrService;
    }

    /**
     * Render the main A-EMR Search and Viewer page.
     */
    public function index()
    {
        if (!auth()->check() || !auth()->user()->canAccessAemr()) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงระบบ A-EMR กรุณาติดต่อผู้ดูแลระบบ');
        }

        return view('admin.aemr.index');
    }

    /**
     * Search patient medical history across hospitals / local HOSxP.
     */
    public function search(Request $request)
    {
        $isBms = session('is_bms_auth', false);
        if (!$isBms && (!auth()->check() || !auth()->user()->canAccessAemr())) {
            return response()->json(['success' => false, 'message' => 'คุณไม่มีสิทธิ์เข้าถึงระบบ A-EMR'], 403);
        }

        $request->validate([
            'cid' => 'required|string',
            'reason' => 'nullable|string',
        ]);

        $startTime = microtime(true);
        $cid = preg_replace('/\D/', '', $request->input('cid'));
        $reason = $request->input('reason', $isBms ? 'การตรวจรักษาทางคลินิก (เปิดผ่าน HOSxP)' : 'การตรวจรักษาทั่วไป');

        if (strlen($cid) !== 13) {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาระบุเลขประจำตัวประชาชน 13 หลักให้ถูกต้อง',
            ], 422);
        }

        $result = $this->aemrService->searchPatientByCid($cid);
        $latencyMs = round((microtime(true) - $startTime) * 1000);

        // Determine log status
        $status = 'ERROR';
        $targetHn = null;
        $targetHospCode = null;
        $recordCount = 0;

        if (!empty($result['success'])) {
            if (!empty($result['found'])) {
                $status = 'SUCCESS';
                $targetHn = $result['patient']['hn'] ?? null;
                $targetHospCode = $result['hospital']['code'] ?? null;
                $recordCount = $result['total_visits_found'] ?? count($result['visits'] ?? []);
            } else {
                $status = 'NOT_FOUND';
            }
        }

        // Save Audit Trail Log to Database (Supports both Web User and HOSxP Session Clinician)
        $userId = $isBms ? null : (auth()->check() ? auth()->id() : null);
        $userName = $isBms ? session('bms_user_name', 'ผู้ใช้งาน HOSxP') : (auth()->user()->name ?? 'User');
        $username = $isBms ? session('bms_doctor_code', 'HOSxP') : (auth()->user()->email ?? auth()->user()->name);
        $userRole = $isBms ? session('bms_position', 'แพทย์/พยาบาล') : (auth()->user()->role ?? 'staff');
        $userHospCode = $isBms ? session('bms_hospcode', null) : (auth()->user()->hospcode ?? null);
        $providerId = $isBms ? (session('bms_user_cid') ?: session('bms_doctor_code')) : (auth()->user()->provider_id ?? null);

        try {
            AemrAccessLog::create([
                'user_id'          => $userId,
                'username'         => $username,
                'user_name'        => $userName,
                'user_role'        => $userRole,
                'user_hospcode'    => $userHospCode,
                'provider_id'      => $providerId,
                'action'           => 'SEARCH_CID',
                'target_cid'       => $cid,
                'target_hn'        => $targetHn,
                'target_hospcode'  => $targetHospCode,
                'reason'           => $reason,
                'ip_address'       => $request->ip() ?: '127.0.0.1',
                'user_agent'       => substr($request->userAgent() ?? '', 0, 500),
                'request_url'      => substr($request->fullUrl(), 0, 500),
                'http_method'      => $request->method(),
                'status'           => $status,
                'http_status_code' => 200,
                'response_time_ms' => $latencyMs,
                'record_count'     => $recordCount,
                'error_message'    => empty($result['success']) ? ($result['message'] ?? 'Search failed') : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Failed to write EMR audit log: " . $e->getMessage());
        }

        // Also write to standard application log with masked CID (PDPA-safe)
        $maskedCid = strlen($cid) >= 4
            ? str_repeat('X', max(0, strlen($cid) - 4)) . substr($cid, -4)
            : 'XXXX';
        Log::info("[A-EMR Audit] User: {$userName} (Role: {$userRole}, Hosp: {$userHospCode}) searched CID: {$maskedCid}, Status: {$status}, Latency: {$latencyMs}ms");

        return response()->json($result);
    }

    /**
     * Get detailed medications, lab results, and diagnoses for a specific visit.
     */
    public function visitDetail(Request $request)
    {
        $isBms = session('is_bms_auth', false);
        if (!$isBms && (!auth()->check() || !auth()->user()->canAccessAemr())) {
            return response()->json(['success' => false, 'message' => 'คุณไม่มีสิทธิ์เข้าถึงระบบ A-EMR'], 403);
        }

        $request->validate([
            'vn' => 'required|string',
            'hospital_code' => 'nullable|string',
            'cid' => 'nullable|string',
            'hn' => 'nullable|string',
        ]);

        $startTime = microtime(true);
        $vn = $request->input('vn');
        $hospitalCode = $request->input('hospital_code');
        $cid = preg_replace('/\D/', '', $request->input('cid', ''));
        $hn = $request->input('hn');

        $result = $this->aemrService->getVisitDetail($vn, $hospitalCode, $hn);
        $latencyMs = round((microtime(true) - $startTime) * 1000);

        $status = (!empty($result['success']) && (!isset($result['found']) || $result['found'] === true)) ? 'SUCCESS' : 'NOT_FOUND';
        if (empty($result['success'])) {
            $status = 'ERROR';
        }

        $userId = $isBms ? null : (auth()->check() ? auth()->id() : null);
        $userName = $isBms ? session('bms_user_name', 'ผู้ใช้งาน HOSxP') : (auth()->user()->name ?? 'User');
        $username = $isBms ? session('bms_doctor_code', 'HOSxP') : (auth()->user()->email ?? auth()->user()->name);
        $userRole = $isBms ? session('bms_position', 'แพทย์/พยาบาล') : (auth()->user()->role ?? 'staff');
        $userHospCode = $isBms ? session('bms_hospcode', null) : (auth()->user()->hospcode ?? null);
        $providerId = $isBms ? (session('bms_user_cid') ?: session('bms_doctor_code')) : (auth()->user()->provider_id ?? null);

        // Save Audit Trail Log for visit detail
        try {
            AemrAccessLog::create([
                'user_id'          => $userId,
                'username'         => $username,
                'user_name'        => $userName,
                'user_role'        => $userRole,
                'user_hospcode'    => $userHospCode,
                'provider_id'      => $providerId,
                'action'           => 'VIEW_VISIT_DETAIL',
                'target_cid'       => $cid ?: null,
                'target_vn'        => $vn,
                'target_hospcode'  => $hospitalCode,
                'reason'           => 'ดูรายละเอียดใบสั่งยาและผลตรวจ (Visit: ' . $vn . ')',
                'ip_address'       => $request->ip() ?: '127.0.0.1',
                'user_agent'       => substr($request->userAgent() ?? '', 0, 500),
                'request_url'      => substr($request->fullUrl(), 0, 500),
                'http_method'      => $request->method(),
                'status'           => $status,
                'http_status_code' => 200,
                'response_time_ms' => $latencyMs,
                'record_count'     => count($result['medications'] ?? []) + count($result['lab_results'] ?? []),
                'error_message'    => empty($result['success']) ? ($result['message'] ?? 'Fetch failed') : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Failed to write EMR visit audit log: " . $e->getMessage());
        }

        return response()->json($result);
    }


    /**
     * View Audit Logs for A-EMR (Strictly Admin Only).
     */
    public function logs(Request $request)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            abort(403, 'เฉพาะผู้ดูแลระบบ (Admin) เท่านั้นที่มีสิทธิ์เข้าถึงประวัติการใช้งาน Audit Log');
        }

        $query = AemrAccessLog::query();

        // Filters
        if ($search = trim($request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $cleanCid = preg_replace('/\D/', '', $search);
                $q->where('user_name', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('reason', 'like', "%{$search}%")
                  ->orWhere('target_vn', 'like', "%{$search}%")
                  ->orWhere('ip_address', 'like', "%{$search}%");
                if (strlen($cleanCid) >= 4) {
                    $q->orWhere('target_cid', 'like', "%{$cleanCid}%");
                }
            });
        }

        if ($action = $request->input('action')) {
            $query->where('action', $action);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($hospcode = $request->input('hospcode')) {
            $query->where(function ($q) use ($hospcode) {
                $q->where('user_hospcode', $hospcode)
                  ->orWhere('target_hospcode', $hospcode);
            });
        }

        // Date range filtering
        $dateStart = $request->input('date_start');
        $dateEnd = $request->input('date_end');

        if ($dateStart && $dateEnd) {
            $query->whereBetween('created_at', [
                Carbon::parse($dateStart)->startOfDay(),
                Carbon::parse($dateEnd)->endOfDay(),
            ]);
        } elseif ($dateStart) {
            $query->where('created_at', '>=', Carbon::parse($dateStart)->startOfDay());
        } elseif ($dateEnd) {
            $query->where('created_at', '<=', Carbon::parse($dateEnd)->endOfDay());
        }

        // Handle CSV Export
        if ($request->input('export') === 'csv') {
            return $this->exportLogsCsv($query);
        }

        // Statistics Summary
        $todayCount = AemrAccessLog::whereDate('created_at', Carbon::today())->count();
        $monthCount = AemrAccessLog::whereMonth('created_at', Carbon::now()->month)
                                  ->whereYear('created_at', Carbon::now()->year)
                                  ->count();
        $uniqueUsersCount = AemrAccessLog::distinct('user_id')->count('user_id');
        $avgLatency = round((float)AemrAccessLog::avg('response_time_ms'), 1);

        $logs = $query->orderBy('id', 'desc')->paginate(30)->withQueryString();
        $hospitals = Hospital::orderBy('hospcode')->get();

        return view('admin.aemr.logs', compact(
            'logs',
            'hospitals',
            'todayCount',
            'monthCount',
            'uniqueUsersCount',
            'avgLatency'
        ));
    }

    /**
     * Export Audit Logs to CSV for compliance audits.
     */
    protected function exportLogsCsv($query)
    {
        $fileName = 'aemr_audit_logs_' . date('Y-m-d_His') . '.csv';
        $records = $query->orderBy('id', 'desc')->limit(5000)->get();

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($records) {
            $file = fopen('php://output', 'w');
            // Add UTF-8 BOM for Excel compatibility
            fputs($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'ID',
                'วันและเวลา',
                'ผู้ใช้งาน',
                'บทบาท',
                'รหัส รพ. ผู้ใช้',
                'การกระทำ (Action)',
                'เลขบัตร ปชช. (CID)',
                'เลข VN/AN',
                'รหัส รพ. ปลายทาง',
                'วัตถุประสงค์ (PDPA Reason)',
                'IP Address',
                'สถานะ',
                'HTTP Code',
                'ความเร็ว (ms)',
                'จำนวนรายการ',
            ]);

            foreach ($records as $log) {
                fputcsv($file, array_map([$this, 'sanitizeCsvCell'], [
                    $log->id,
                    $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : '',
                    $log->user_name . ' (' . ($log->username ?? '-') . ')',
                    $log->user_role,
                    $log->user_hospcode,
                    $log->action,
                    $log->target_cid ? "'" . $log->target_cid : '-',
                    $log->target_vn ?? '-',
                    $log->target_hospcode ?? '-',
                    $log->reason,
                    $log->ip_address,
                    $log->status,
                    $log->http_status_code,
                    $log->response_time_ms,
                    $log->record_count,
                ]));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Test server-side connectivity and SSL verification to BMS PasteJSON.
     */
    public function testBmsConnection(\App\Services\Bms\BmsSessionService $bmsService)
    {
        if (!auth()->check() || !auth()->user()->canAccessAemr()) {
            return response()->json(['success' => false, 'message' => 'คุณไม่มีสิทธิ์เข้าถึงระบบ A-EMR'], 403);
        }

        $result = $bmsService->testPasteJsonConnection();

        return response()->json([
            'success' => $result['ok'],
            'result'  => $result,
        ]);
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

    /**
     * Dedicated A-EMR Clinical Viewer for HOSxP (Frameless / Doctor-friendly).
     */
    public function hosxpViewer(Request $request)
    {
        $isBms = session('is_bms_auth', false);
        if (!$isBms && (!auth()->check() || !auth()->user()->canAccessAemr())) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงระบบ A-EMR กรุณาติดต่อผู้ดูแลระบบ');
        }

        $cid = preg_replace('/\D/', '', $request->input('cid', ''));
        $hn = $request->input('hn', '');
        $vn = $request->input('vn', '');

        $currentUser = auth()->check() ? auth()->user() : (object)[
            'name'        => session('bms_user_name', 'ผู้ใช้งาน HOSxP'),
            'role'        => session('bms_position', 'แพทย์/พยาบาล'),
            'hospcode'    => session('bms_hospcode', ''),
            'provider_id' => session('bms_user_cid', session('bms_doctor_code', '')),
        ];

        return view('bms.aemr.viewer', [
            'initialCid' => $cid,
            'initialHn'  => $hn,
            'initialVn'  => $vn,
            'user'       => $currentUser,
        ]);
    }
}

