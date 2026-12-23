<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\MainSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AgentApiController extends Controller
{
    /**
     * Return curated ICD-10 PP Lookup list for Agent.
     */
    public function getIcd10Lookup(Request $request)
    {
        $cacheKey = 'agent_lookup_icd10_pp';
        $data = Cache::remember($cacheKey, 3600, function () {
            return \App\Http\Controllers\Web\AgentWebController::getPpIcd10List();
        });

        return response()->json([
            'status' => 'success',
            'version' => '1.0.0',
            'count' => count($data),
            'data' => $data,
        ]);
    }

    /**
     * Resolve authenticated Hospital model with ingest ability (never trust request hospcode).
     */
    private function requireHospital(): ?Hospital
    {
        $user = Auth::user();
        if (!$user instanceof Hospital || !$user->is_active || !$user->tokenCan('ingest')) {
            return null;
        }
        return $user;
    }

    /**
     * Return remote config and schedule for the connected Hospital Agent.
     */
    public function getConfig(Request $request)
    {
        $hospital = $this->requireHospital();
        if (!$hospital || empty($hospital->hospcode)) {
            return response()->json(['status' => 'unauthorized', 'message' => 'Unauthorized'], 403);
        }
        $hospcode = $hospital->hospcode;

        // All hospital codes in province
        $provinceHospitals = Hospital::pluck('hospcode')->filter()->values()->toArray();
        if (empty($provinceHospitals)) {
            $provinceHospitals = ['10989', '10985', '10986', '10987', '10988', '10990', '10703'];
        }

        // Check if there is a pending remote sync task for this hospital
        $pendingTask = Cache::get("agent_remote_task_{$hospcode}");

        $latestAgentVersion = \App\Http\Controllers\Web\AgentWebController::getLatestAgentVersion();

        $schedule = \App\Models\AgentSchedule::getForHospital($hospcode);

        // ถ้ายังไม่ได้ Upgrade Structure จะส่ง null เพื่อให้ agent คงค่าเดิม
        try {
            $hosxpVersion = (string) DB::table('hospital_config')->where('hospcode', $hospcode)->value('hosxp_version');
        } catch (\Throwable $e) {
            $hosxpVersion = null;
        }

        return response()->json([
            'status' => 'success',
            'hospital_code' => $hospcode,
            'settings' => [
                'schedule' => [
                    'interval_hours'     => (int)($schedule->interval_hours ?? 1),
                    'start_minute'       => (int)($schedule->start_minute ?? 10),
                    'opd_days_back'      => (int)($schedule->opd_days_back ?? 5),
                    'ipd_days_back'      => (int)($schedule->ipd_days_back ?? 30),
                    'bed_interval_mins'  => (int)($schedule->bed_interval_mins ?? 15),
                    'master_sync_hour'   => (int)($schedule->master_sync_hour ?? 2),
                    'master_sync_minute' => (int)($schedule->master_sync_minute ?? 0),
                    'master_sync_active' => (bool)($schedule->master_sync_active ?? true),
                    'is_active'          => (bool)($schedule->is_active ?? true),
                ],
                'opd_cron' => MainSetting::get('agent_opd_cron', '0 */2 * * *'),
                'ipd_cron' => MainSetting::get('agent_ipd_cron', '0 */2 * * *'),
                'bed_cron' => MainSetting::get('agent_bed_cron', '*/15 * * * *'),
                'sync_days_back' => (int)($schedule->sync_days_back ?? 10),
                'chunk_size' => 200,
                'hosxp_version' => $hosxpVersion,
                'province_hospcodes' => $provinceHospitals,
                'main_sss_hospcode' => MainSetting::get('opoh_hub_hospcode', '10703'),
                'latest_agent_version' => $latestAgentVersion,
                'agent_download_url' => url('/api/agent/download-latest'),
            ],
            'queries' => \App\Http\Controllers\Web\AgentWebController::getActiveQueries(),
            'queries_version' => MainSetting::get('agent_queries_version', '2026.09.23.2'),
            'pending_task' => $pendingTask,
        ]);
    }

    /**
     * Heartbeat endpoint for Agent to report its health and status.
     */
    public function heartbeat(Request $request)
    {
        $hospital = $this->requireHospital();
        if (!$hospital || empty($hospital->hospcode)) {
            return response()->json(['status' => 'unauthorized', 'message' => 'Unauthorized'], 403);
        }
        $hospcode = $hospital->hospcode;

        $request->validate([
            'version'       => ['nullable', 'string', 'max:50'],
            'status'        => ['nullable', 'string', 'max:50'],
            'db_status'     => ['nullable', 'string', 'max:50'],
            'hostname'      => ['nullable', 'string', 'max:255'],
            'port'          => ['nullable', 'integer', 'min:1', 'max:65535'],
            'last_error'    => ['nullable', 'string', 'max:2000'],
            'recent_logs'   => ['nullable', 'array', 'max:200'],
            'last_sync_opd' => ['nullable', 'string', 'max:50'],
            'last_sync_ipd' => ['nullable', 'string', 'max:50'],
            'last_sync_bed' => ['nullable', 'string', 'max:50'],
        ]);

        $port = (int) $request->input('port', 8989);
        if ($port < 1 || $port > 65535) {
            $port = 8989;
        }
        $clientIp = $request->ip();
        $host = in_array($clientIp, ['127.0.0.1', '::1']) ? '127.0.0.1' : $clientIp;
        $agentUrl = "http://{$host}:{$port}";

        $payload = [
            'hospcode' => $hospcode,
            'version' => $request->input('version', '1.0.0'),
            'status' => $request->input('status', 'running'),
            'db_status' => $request->input('db_status', 'connected'),
            'last_sync_opd' => $request->input('last_sync_opd'),
            'last_sync_ipd' => $request->input('last_sync_ipd'),
            'last_sync_bed' => $request->input('last_sync_bed'),
            'last_error' => $request->input('last_error'),
            'recent_logs' => $request->input('recent_logs', []),
            'hostname' => $request->input('hostname'),
            'ip' => $clientIp,
            'agent_url' => $agentUrl,
            'updated_at' => now()->toDateTimeString(),
        ];

        // Store live heartbeat in cache for 10 minutes
        Cache::put("agent_heartbeat_{$hospcode}", $payload, 600);

        // Auto-clear pending update_agent task once agent reports target version
        $pendingTask = Cache::get("agent_remote_task_{$hospcode}");
        if ($pendingTask && isset($pendingTask['type']) && $pendingTask['type'] === 'update_agent') {
            $reportedVer = trim((string)$request->input('version', ''));
            $targetVer = trim((string)($pendingTask['target_version'] ?? ''));
            if ($reportedVer !== '' && $targetVer !== '' && version_compare($reportedVer, $targetVer, '>=')) {
                Cache::forget("agent_remote_task_{$hospcode}");
            }
        }

        // Persist last error if reported
        if ($request->filled('last_error')) {
            Cache::put("agent_last_error_{$hospcode}", [
                'error'     => $request->input('last_error'),
                'timestamp' => now()->toDateTimeString(),
            ], 86400 * 30);
        }

        // Store recent logs if provided
        if ($request->has('recent_logs') && is_array($request->input('recent_logs'))) {
            Cache::put("agent_log_history_{$hospcode}", $request->input('recent_logs'), 86400 * 7);
        }

        return response()->json(['status' => 'success', 'message' => 'Heartbeat received']);
    }

    /**
     * Acknowledge/complete a remote sync task.
     */
    public function completeTask(Request $request)
    {
        $hospital = $this->requireHospital();
        if (!$hospital || empty($hospital->hospcode)) {
            return response()->json(['status' => 'unauthorized', 'message' => 'Unauthorized'], 403);
        }
        $hospcode = $hospital->hospcode;

        $request->validate([
            'task_id' => ['nullable', 'string', 'max:100'],
        ]);

        $taskId = (string) $request->input('task_id', '');

        Cache::forget("agent_remote_task_{$hospcode}");

        return response()->json(['status' => 'success', 'message' => "Task {$taskId} completed"]);
    }

    /**
     * Verify Token and Hospital Code authenticity.
     */
    public function verifyToken(Request $request)
    {
        $hospital = $this->requireHospital();
        if (!$hospital) {
            return response()->json(['status' => 'unauthorized', 'message' => 'Token ไม่ถูกต้องหรือไม่มีสิทธิ์ใช้งาน'], 401);
        }

        $tokenHospcode = $hospital->hospcode;
        $requestedHospcode = $request->input('hospcode');

        if ($requestedHospcode && $tokenHospcode !== $requestedHospcode) {
            $expectedHospital = Hospital::where('hospcode', $requestedHospcode)->first();
            $expectedName = $expectedHospital ? $expectedHospital->name : "รหัส {$requestedHospcode}";

            return response()->json([
                'status'              => 'mismatch',
                'matched'             => false,
                'token_hospital_code' => $tokenHospcode,
                'token_hospital_name' => $hospital->name,
                'requested_hospcode'  => $requestedHospcode,
                'message'             => "❌ Token ไม่ตรงกับโรงพยาบาล! (Token นี้เป็นของ {$hospital->name} [{$tokenHospcode}] ไม่ใช่ของ {$expectedName} [{$requestedHospcode}])",
            ], 403);
        }

        return response()->json([
            'status'        => 'success',
            'matched'       => true,
            'hospital_code' => $hospital->hospcode,
            'hospital_name' => $hospital->name,
            'message'       => "ยืนยัน Token สำเร็จสำหรับ {$hospital->name} ({$hospital->hospcode})",
        ]);
    }

    /**
     * Long-polling endpoint for Hospital Agent to receive real-time EMR query tasks.
     * Zero-Port Architecture: Agent initiates outbound connection.
     */
    public function pollAemrTask(Request $request)
    {
        $hospital = $this->requireHospital();
        if (!$hospital || empty($hospital->hospcode)) {
            return response()->json(['status' => 'unauthorized', 'message' => 'Unauthorized'], 403);
        }
        $hospcode = $hospital->hospcode;

        // Long-poll: check Cache for up to 15 seconds (sleep 200ms interval)
        $cacheKey = "agent_aemr_task_{$hospcode}";
        $maxIterations = 75; // 75 * 200ms = 15 seconds max execution
        
        for ($i = 0; $i < $maxIterations; $i++) {
            $task = Cache::get($cacheKey);
            if ($task) {
                // Task found, remove from queue so it's not processed twice
                Cache::forget($cacheKey);
                return response()->json([
                    'status' => 'has_task',
                    'task'   => $task,
                ]);
            }
            usleep(200000); // 200 ms
        }

        return response()->json([
            'status' => 'no_task',
        ]);
    }

    /**
     * Submit EMR query result from Hospital Agent back to Central Server.
     */
    public function submitAemrResult(Request $request)
    {
        $hospital = $this->requireHospital();
        if (!$hospital || empty($hospital->hospcode)) {
            return response()->json(['status' => 'unauthorized', 'message' => 'Unauthorized'], 403);
        }
        $hospcode = $hospital->hospcode;

        $request->validate([
            'task_id' => ['required', 'string', 'max:100'],
            'found'   => ['nullable', 'boolean'],
            'success' => ['nullable', 'boolean'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $taskId = $request->input('task_id');
        $data = $request->input('data');
        $found = (bool)$request->input('found', false);
        $success = (bool)$request->input('success', true);
        $message = $request->input('message', '');

        if (!$hospcode || !$taskId) {
            return response()->json(['status' => 'error', 'message' => 'Missing hospcode or task_id'], 422);
        }

        $resultPayload = [
            'hospcode'   => $hospcode,
            'task_id'    => $taskId,
            'success'    => $success,
            'found'      => $found,
            'message'    => $message,
            'data'       => $data,
            'updated_at' => microtime(true),
        ];

        // Store result in cache for 60 seconds
        Cache::put("agent_aemr_result_{$taskId}_{$hospcode}", $resultPayload, 60);

        return response()->json(['status' => 'success', 'message' => 'EMR result received']);
    }
}
