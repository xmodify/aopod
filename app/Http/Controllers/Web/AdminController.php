<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function index()
    {
        if (!auth()->check()) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }
        return view('admin.index');
    }

    public function settings()
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }
        try {
            $bedTypes = \App\Models\IpdBedType::all();
        } catch (\Throwable $e) {
            $bedTypes = collect();
        }

        try {
            $hospitals = \App\Models\Hospital::where('is_active', true)->where('hospcode', '!=', '00025')->get();
        } catch (\Throwable $e) {
            $hospitals = collect();
        }

        // ถ้ายังไม่ได้ Upgrade Structure (ไม่มีคอลัมน์ hosxp_version) หน้า settings ต้องยังเปิดได้
        try {
            $hosxpVersions = DB::table('hospital_config')->pluck('hosxp_version', 'hospcode');
            $hosxpVersionReady = true;
        } catch (\Throwable $e) {
            $hosxpVersions = collect();
            $hosxpVersionReady = false;
        }

        $mophSettings = [
            'provider_id_active' => \App\Models\MainSetting::get('provider_id_active', config('moph.provider_id_active', 'Y')),
            'health_id_client_id' => \App\Models\MainSetting::get('health_id_client_id', config('moph.health_id.client_id', '')),
            'has_health_id_client_secret' => \App\Models\MainSetting::hasValue('health_id_client_secret') || !empty(config('moph.health_id.client_secret', '')),
            'provider_id_client_id' => \App\Models\MainSetting::get('provider_id_client_id', config('moph.provider_id.client_id', '')),
            'has_provider_id_secret_key' => \App\Models\MainSetting::hasValue('provider_id_secret_key') || !empty(config('moph.provider_id.secret_key', '')),
            'moph_alert_active' => \App\Models\MainSetting::get('moph_alert_active', config('moph.alert.active', 'N')),
            'moph_alert_client_id' => \App\Models\MainSetting::get('moph_alert_client_id', config('moph.alert.client_id', '')),
            'has_moph_alert_client_secret' => \App\Models\MainSetting::hasValue('moph_alert_client_secret') || !empty(config('moph.alert.client_secret', '')),
        ];

        $smartEmrEnabledRaw = \App\Models\MainSetting::get('smart_emr_enabled');
        $smartEmrSettings = [
            'enabled' => ($smartEmrEnabledRaw === null || $smartEmrEnabledRaw === '')
                ? (bool) config('services.smartemr.enabled', true)
                : in_array(strtoupper((string) $smartEmrEnabledRaw), ['Y', '1', 'TRUE'], true),
            'url' => \App\Models\MainSetting::get('smart_emr_url', ''),
            'default_url' => config('services.smartemr.url', 'http://sr10.moph.go.th/api/smartemr'),
            'has_api_key' => \App\Models\MainSetting::hasValue('smart_emr_api_key') || !empty(config('services.smartemr.api_key', '')),
            'has_db_api_key' => \App\Models\MainSetting::hasValue('smart_emr_api_key'),
            'connect_timeout' => (float) \App\Models\MainSetting::get('smart_emr_connect_timeout', config('services.smartemr.connect_timeout', 2.0)),
            'timeout' => (float) \App\Models\MainSetting::get('smart_emr_timeout', config('services.smartemr.timeout', 3.5)),
        ];

        return view('admin.settings', compact('bedTypes', 'hospitals', 'mophSettings', 'smartEmrSettings', 'hosxpVersions', 'hosxpVersionReady'));
    }

    /**
     * หน้า Server Monitor: สถานะ Scheduler + cron, สำรองข้อมูล และ Log ระบบ
     * (ข้อมูลของแต่ละแท็บดึงเองในพาร์เชียล / ผ่าน AJAX)
     */
    public function monitor()
    {
        return view('admin.monitor');
    }

    public function updateHosxpVersion(Request $request, $hospcode)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $request->validate([
            'hosxp_version' => ['nullable', 'string', 'in:v3,xe4'],
        ]);

        $hospital = \App\Models\Hospital::where('hospcode', $hospcode)->firstOrFail();

        try {
            $query = DB::table('hospital_config')->where('hospcode', $hospcode);
            $values = ['hosxp_version' => $request->input('hosxp_version')];

            if ($query->exists()) {
                $query->update($values);
            } else {
                DB::table('hospital_config')->insert($values + [
                    'hospcode' => $hospcode,
                    'hospname' => $hospital->name,
                ]);
            }

            return response()->json(['success' => true, 'message' => 'บันทึกรุ่น HOSxP เรียบร้อยแล้ว']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin updateHosxpVersion error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการบันทึกรุ่น HOSxP'], 500);
        }
    }

    public function updateMophSettings(Request $request)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $request->validate([
            'provider_id_active' => ['nullable', 'string', 'in:Y,N'],
            'health_id_client_id' => ['nullable', 'string'],
            'health_id_client_secret' => ['nullable', 'string'],
            'provider_id_client_id' => ['nullable', 'string'],
            'provider_id_secret_key' => ['nullable', 'string'],
            'moph_alert_active' => ['nullable', 'string', 'in:Y,N'],
            'moph_alert_client_id' => ['nullable', 'string'],
            'moph_alert_client_secret' => ['nullable', 'string'],
        ]);

        try {
            \App\Models\MainSetting::set('provider_id_active', $request->has('provider_id_active') ? 'Y' : 'N');
            \App\Models\MainSetting::set('health_id_client_id', $request->health_id_client_id ?? '');
            \App\Models\MainSetting::set('provider_id_client_id', $request->provider_id_client_id ?? '');
            \App\Models\MainSetting::set('moph_alert_active', $request->has('moph_alert_active') ? 'Y' : 'N');
            \App\Models\MainSetting::set('moph_alert_client_id', $request->moph_alert_client_id ?? '');

            // Only update secrets when admin explicitly types a new value (blank = keep existing encrypted secret)
            foreach (['health_id_client_secret', 'provider_id_secret_key', 'moph_alert_client_secret'] as $secretKey) {
                $newVal = trim((string) $request->input($secretKey, ''));
                if ($newVal !== '') {
                    \App\Models\MainSetting::set($secretKey, $newVal);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'บันทึกการตั้งค่า Provider ID และ 2FA สำเร็จแล้ว'
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin updateMophSettings error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการบันทึกการตั้งค่า'
            ], 500);
        }
    }

    public function updateSmartEmrSettings(Request $request)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $validated = $request->validate([
            'smart_emr_enabled' => ['nullable', 'string', 'in:Y,N'],
            'smart_emr_url' => ['nullable', 'url:http,https', 'max:255'],
            'smart_emr_api_key' => ['nullable', 'string', 'max:255'],
            'smart_emr_clear_api_key' => ['nullable', 'boolean'],
        ], [
            'smart_emr_url.url' => 'URL ของ Smart EMR ต้องขึ้นต้นด้วย http:// หรือ https://',
        ]);

        try {
            \App\Models\MainSetting::set('smart_emr_enabled', $request->has('smart_emr_enabled') ? 'Y' : 'N');
            \App\Models\MainSetting::set('smart_emr_url', rtrim(trim((string) ($validated['smart_emr_url'] ?? '')), '/'));

            if ($request->boolean('smart_emr_clear_api_key')) {
                \App\Models\MainSetting::set('smart_emr_api_key', '');
            } else {
                $newKey = trim((string) $request->input('smart_emr_api_key', ''));
                if ($newKey !== '') {
                    \App\Models\MainSetting::set('smart_emr_api_key', $newKey);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'บันทึกการตั้งค่า Smart EMR สำเร็จแล้ว',
                'has_db_api_key' => \App\Models\MainSetting::hasValue('smart_emr_api_key'),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Admin updateSmartEmrSettings error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการบันทึกการตั้งค่า Smart EMR',
            ], 500);
        }
    }

    public function testSmartEmrConnection(\App\Services\SmartEmrService $smartEmrService)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $result = $smartEmrService->testConnection();
        return response()->json($result, 200);
    }

    public function createBedType(Request $request)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $request->validate([
            'bed_code' => ['required', 'string', 'max:6', 'unique:ipd_bed_type,bed_code'],
            'bed_name' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:100'],
        ]);

        try {
            \App\Models\IpdBedType::create([
                'bed_code' => $request->bed_code,
                'bed_name' => $request->bed_name,
                'unit' => $request->unit,
            ]);

            return response()->json(['success' => true, 'message' => 'เพิ่มประเภทเตียงเรียบร้อยแล้ว']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin createBedType error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการเพิ่มประเภทเตียง'], 500);
        }
    }

    public function updateBedType(Request $request, $bed_code)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $bedType = \App\Models\IpdBedType::where('bed_code', $bed_code)->firstOrFail();

        $request->validate([
            'bed_name' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:100'],
        ]);

        try {
            $bedType->update([
                'bed_name' => $request->bed_name,
                'unit' => $request->unit,
            ]);

            return response()->json(['success' => true, 'message' => 'แก้ไขประเภทเตียงเรียบร้อยแล้ว']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin updateBedType error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการแก้ไขประเภทเตียง'], 500);
        }
    }

    public function deleteBedType($bed_code)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        try {
            $bedType = \App\Models\IpdBedType::where('bed_code', $bed_code)->firstOrFail();
            $bedType->delete();
            return response()->json(['success' => true, 'message' => 'ลบประเภทเตียงเรียบร้อยแล้ว']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin deleteBedType error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบประเภทเตียง'], 500);
        }
    }

    public function gitPull()
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'คุณไม่มีสิทธิ์ดำเนินการนี้'
            ], 403);
        }

        if (!config('app.allow_web_git_pull', true)) {
            return response()->json([
                'success' => false,
                'message' => 'ปิดการใช้งาน Git Pull ผ่านหน้าเว็บไว้ (ALLOW_WEB_GIT_PULL=false)'
            ], 403);
        }

        \Illuminate\Support\Facades\Log::warning('[Security Audit] Admin triggered web gitPull', [
            'admin_id'    => auth()->id(),
            'admin_email' => auth()->user()?->email,
            'ip'          => request()->ip(),
        ]);

        try {
            // Ensure working directory is always the project root
            $baseDir = base_path();
            chdir($baseDir);

            $output = [];
            $exitCode = 0;

            // Execute git reset --hard
            exec('git reset --hard 2>&1', $output, $exitCode);
            $resetOutput = implode("\n", $output);

            if ($exitCode !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Git Reset Failed: ' . $resetOutput
                ], 500);
            }

            // Execute git pull origin main
            $output = [];
            exec('git pull origin main 2>&1', $output, $exitCode);
            $pullOutput = implode("\n", $output);

            if ($exitCode !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Git Pull Failed: ' . $pullOutput
                ], 500);
            }

            $stripAnsi = function ($text) {
                return preg_replace('/\x1b\[[0-9;]*[a-zA-Z]/', '', (string)$text);
            };

            // Execute composer install if composer is present
            $output = [];
            exec('composer install --no-interaction --no-ansi --no-dev --optimize-autoloader 2>&1', $output, $exitCode);
            $composerOutput = implode("\n", $output);

            if ($exitCode !== 0) {
                $output = [];
                exec('php composer.phar install --no-interaction --no-ansi --no-dev --optimize-autoloader 2>&1', $output, $exitCode);
                if ($exitCode !== 0) {
                    $composerOutput = "ข้าม Composer Install (ปกติหากไม่ได้ติดตั้ง Composer ในระบบ หรือไม่มีแพ็กเกจใหม่)";
                } else {
                    $composerOutput = implode("\n", $output);
                }
            }

            // Execute php artisan optimize:clear directly via Artisan facade
            \Illuminate\Support\Facades\Artisan::call('optimize:clear');
            $artisanOutput = trim(\Illuminate\Support\Facades\Artisan::output());
            if (empty($artisanOutput)) {
                $artisanOutput = "เคลียร์แคชระบบสำเร็จ (config, cache, compiled, events, routes, views)";
            }

            $cleanReset = $stripAnsi($resetOutput);
            $cleanPull = $stripAnsi($pullOutput);
            $cleanComposer = $stripAnsi($composerOutput);
            $cleanArtisan = $stripAnsi($artisanOutput);

            return response()->json([
                'success' => true,
                'message' => "ดึงข้อมูลจาก Git และเคลียร์แคชระบบสำเร็จแล้ว!\n\n[Git Reset]:\n{$cleanReset}\n\n[Git Pull]:\n{$cleanPull}\n\n[Composer]:\n{$cleanComposer}\n\n[Artisan Optimize]:\n{$cleanArtisan}"
            ]);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin gitPull error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการรันคำสั่งอัปเดต กรุณาตรวจสอบ Log ของเซิร์ฟเวอร์'
            ], 500);
        }
    }

    public function upgradeStructureStream()
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }

        return response()->stream(function () {
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', 1);
            }
            @ini_set('zlib.output_compression', 0);
            @ini_set('implicit_flush', 1);
            
            // Clean output buffers
            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            $service = new \App\Services\SchemaUpgradeService();
            $service->upgrade(function ($percent, $step, $status, $details, $changes, $seedsSummary) {
                echo "data: " . json_encode([
                    'percent' => $percent,
                    'step' => $step,
                    'status' => $status,
                    'details' => $details,
                    'changes' => $changes,
                    'seeds_summary' => $seedsSummary
                ], JSON_UNESCAPED_UNICODE) . "\n\n";
                flush();
            });
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function upgradeStructure()
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'คุณไม่มีสิทธิ์ดำเนินการนี้'
            ], 403);
        }

        try {
            // Keep a legacy fallback or simple check endpoint if needed, but we can return success
            return response()->json([
                'success' => true,
                'message' => 'พร้อมสำหรับการปรับปรุงโครงสร้าง'
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin upgradeStructure error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการปรับปรุงโครงสร้าง'
            ], 500);
        }
    }

    public function users()
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }
        $users = \App\Models\User::with('hospital')->get();
        $hospitals = \App\Models\Hospital::where('is_active', true)->orderBy('hospcode', 'asc')->get();
        return view('admin.users', compact('users', 'hospitals'));
    }

    /**
     * Search personnel/doctors from master_doctor (synced from HOSxP doctor table)
     * for auto-filling the Add User modal.
     */
    public function searchDoctors(Request $request)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        if (!\Illuminate\Support\Facades\Schema::hasTable('master_doctor')) {
            return response()->json(['success' => true, 'table_ready' => false, 'data' => []]);
        }

        $q = trim((string) $request->query('q', ''));
        $hospcode = trim((string) $request->query('hospcode', ''));

        if ($q === '' && $hospcode === '') {
            return response()->json(['success' => true, 'table_ready' => true, 'data' => []]);
        }

        $query = DB::table('master_doctor as md')
            ->leftJoin('hospitals as h', 'h.hospcode', '=', 'md.hospcode')
            ->select(
                'md.hospcode',
                'h.name as hospital_name',
                'md.code',
                'md.name',
                'md.pname',
                'md.fname',
                'md.lname',
                'md.cid',
                'md.licenseno',
                'md.position_name',
                'md.is_active'
            );

        if ($hospcode !== '') {
            $query->where('md.hospcode', $hospcode);
        }

        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($sub) use ($like) {
                $sub->where('md.name', 'like', $like)
                    ->orWhere('md.fname', 'like', $like)
                    ->orWhere('md.lname', 'like', $like)
                    ->orWhere('md.cid', 'like', $like)
                    ->orWhere('md.licenseno', 'like', $like)
                    ->orWhere('md.code', 'like', $like)
                    ->orWhere('md.position_name', 'like', $like);
            });
        }

        $rows = $query
            ->orderByRaw("CASE WHEN md.is_active = 'Y' THEN 0 ELSE 1 END")
            ->orderBy('md.name')
            ->limit(25)
            ->get();

        $cids = $rows->pluck('cid')
            ->map(fn($c) => preg_replace('/[^0-9]/', '', (string) $c))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $existingCids = [];
        if (!empty($cids)) {
            $existingCids = \App\Models\User::whereIn('cid', $cids)
                ->pluck('cid')
                ->flip()
                ->all();
        }

        $data = $rows->map(function ($r) use ($existingCids) {
            $fullName = trim((string) $r->name);
            if ($fullName === '') {
                $fullName = trim(trim((string) $r->pname) . trim((string) $r->fname) . ' ' . trim((string) $r->lname));
            }
            $cleanCid = preg_replace('/[^0-9]/', '', (string) ($r->cid ?? ''));
            return [
                'hospcode' => (string) $r->hospcode,
                'hospital_name' => (string) ($r->hospital_name ?? $r->hospcode),
                'code' => (string) $r->code,
                'name' => $fullName,
                'position_name' => trim((string) ($r->position_name ?? '')),
                'cid' => $cleanCid,
                'licenseno' => trim((string) ($r->licenseno ?? '')),
                'is_active' => (string) ($r->is_active ?? 'Y'),
                'has_user' => $cleanCid !== '' && isset($existingCids[$cleanCid]),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'table_ready' => true,
            'data' => $data,
        ]);
    }

    public function createUser(Request $request)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $rawCid = preg_replace('/[^0-9]/', '', (string) $request->input('cid', ''));
        $request->merge([
            'cid' => $rawCid !== '' ? $rawCid : null,
            'email' => trim((string) $request->input('email', '')) ?: null,
            'password' => (string) $request->input('password', '') !== '' ? $request->input('password') : null,
        ]);

        $hasCid = $rawCid !== '' && strlen($rawCid) === 13;

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [$hasCid ? 'nullable' : 'required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => [$hasCid ? 'nullable' : 'required', 'string', 'min:8'],
            'role' => ['required', 'string', 'in:user,admin'],
            'hospcode' => ['nullable', 'string', 'max:10'],
            'position' => ['nullable', 'string', 'max:255'],
            'cid' => ['nullable', 'string', 'size:13', 'unique:users,cid'],
            'active' => ['nullable'],
            'allow_death' => ['nullable'],
            'allow_death_dashboard' => ['nullable'],
            'allow_birth' => ['nullable'],
            'allow_birth_dashboard' => ['nullable'],
            'allow_aemr' => ['nullable'],
            'allow_opoh' => ['nullable'],
            'allow_opoh_doctor' => ['nullable'],
            'allow_opoh_drug' => ['nullable'],
        ], [
            'email.required' => 'กรุณากรอกอีเมล หรือระบุเลขบัตรประชาชน 13 หลักสำหรับเข้าสู่ระบบด้วย Provider ID',
            'password.required' => 'กรุณากรอกรหัสผ่าน หรือระบุเลขบัตรประชาชน 13 หลักสำหรับเข้าสู่ระบบด้วย Provider ID',
            'cid.size' => 'เลขบัตรประจำตัวประชาชนต้องมีครบ 13 หลัก',
        ]);

        $email = $request->email ?: "{$rawCid}@aopod.local";
        if (!$request->email && \App\Models\User::where('email', $email)->exists()) {
            return response()->json(['success' => false, 'message' => "อีเมล {$email} ถูกใช้งานแล้วในระบบ"], 422);
        }
        $plainPassword = $request->password ?: \Illuminate\Support\Str::random(32);

        try {
            $allowOpohDoctor = $request->has('allow_opoh_doctor') ? 1 : 0;
            $allowOpohDrug = $request->has('allow_opoh_drug') ? 1 : 0;
            \App\Models\User::create([
                'name' => $request->name,
                'email' => $email,
                'password' => \Illuminate\Support\Facades\Hash::make($plainPassword),
                'role' => $request->role,
                'hospcode' => $request->hospcode,
                'position' => $request->position,
                'cid' => $rawCid !== '' ? $rawCid : null,
                'active' => $request->has('active') ? 'Y' : 'N',
                'allow_death' => $request->has('allow_death') ? 1 : 0,
                'allow_death_dashboard' => $request->has('allow_death_dashboard') ? 1 : 0,
                'allow_birth' => $request->has('allow_birth') ? 1 : 0,
                'allow_birth_dashboard' => $request->has('allow_birth_dashboard') ? 1 : 0,
                'allow_aemr' => $request->has('allow_aemr') ? 1 : 0,
                'allow_opoh' => ($request->has('allow_opoh') || $allowOpohDoctor || $allowOpohDrug) ? 1 : 0,
                'allow_opoh_doctor' => $allowOpohDoctor,
                'allow_opoh_drug' => $allowOpohDrug,
            ]);

            return response()->json(['success' => true, 'message' => 'เพิ่มสมาชิกเรียบร้อยแล้ว']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin createUser error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการเพิ่มสมาชิก'], 500);
        }
    }

    public function updateUser(Request $request, $id)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $user = \App\Models\User::findOrFail($id);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,' . $id],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['required', 'string', 'in:user,admin'],
            'hospcode' => ['nullable', 'string', 'max:10'],
            'position' => ['nullable', 'string', 'max:255'],
            'cid' => ['nullable', 'string', 'max:13', 'unique:users,cid,' . $id],
            'active' => ['nullable'],
            'allow_death' => ['nullable'],
            'allow_death_dashboard' => ['nullable'],
            'allow_birth' => ['nullable'],
            'allow_birth_dashboard' => ['nullable'],
            'allow_aemr' => ['nullable'],
            'allow_opoh' => ['nullable'],
            'allow_opoh_doctor' => ['nullable'],
            'allow_opoh_drug' => ['nullable'],
        ]);

        try {
            $user->name = $request->name;
            $user->email = $request->email;
            $user->role = $request->role;
            $user->hospcode = $request->hospcode;
            $user->position = $request->position;
            $user->cid = $request->cid ? preg_replace('/[^0-9]/', '', $request->cid) : null;
            $user->active = $request->has('active') ? 'Y' : 'N';
            $user->allow_death = $request->has('allow_death') ? 1 : 0;
            $user->allow_death_dashboard = $request->has('allow_death_dashboard') ? 1 : 0;
            $user->allow_birth = $request->has('allow_birth') ? 1 : 0;
            $user->allow_birth_dashboard = $request->has('allow_birth_dashboard') ? 1 : 0;
            $user->allow_aemr = $request->has('allow_aemr') ? 1 : 0;
            $allowOpohDoctor = $request->has('allow_opoh_doctor') ? 1 : 0;
            $allowOpohDrug = $request->has('allow_opoh_drug') ? 1 : 0;
            $user->allow_opoh = ($request->has('allow_opoh') || $allowOpohDoctor || $allowOpohDrug) ? 1 : 0;
            $user->allow_opoh_doctor = $allowOpohDoctor;
            $user->allow_opoh_drug = $allowOpohDrug;
            if ($request->password) {
                $user->password = \Illuminate\Support\Facades\Hash::make($request->password);
            }
            $user->save();

            return response()->json(['success' => true, 'message' => 'แก้ไขข้อมูลสมาชิกเรียบร้อยแล้ว']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin updateUser error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการแก้ไขข้อมูลสมาชิก'], 500);
        }
    }

    public function deleteUser($id)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        try {
            $user = \App\Models\User::findOrFail($id);
            
            if ($user->id === auth()->user()->id) {
                return response()->json(['success' => false, 'message' => 'คุณไม่สามารถลบบัญชีของคุณเองได้'], 400);
            }

            $user->delete();
            return response()->json(['success' => true, 'message' => 'ลบสมาชิกเรียบร้อยแล้ว']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin deleteUser error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบสมาชิก'], 500);
        }
    }

    public function resetPassword($id)
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        try {
            $user = \App\Models\User::findOrFail($id);
            $tempPassword = \Illuminate\Support\Str::password(12, true, true, false, false);
            $user->password = \Illuminate\Support\Facades\Hash::make($tempPassword);
            $user->save();

            // Revoke all active sessions of this user
            if (config('session.driver') === 'database') {
                try {
                    DB::table(config('session.table', 'sessions'))
                        ->where('user_id', $user->id)
                        ->delete();
                } catch (\Throwable $ex) {
                    \Illuminate\Support\Facades\Log::warning('Failed to clear sessions after admin password reset.');
                }
            }

            \Illuminate\Support\Facades\Log::info('[Security Audit] Admin reset user password', [
                'admin_id'       => auth()->id(),
                'target_user_id' => $user->id,
                'ip'             => request()->ip(),
            ]);

            return response()->json([
                'success' => true,
                'message' => "รีเซ็ตรหัสผ่านชั่วคราวสำเร็จ: {$tempPassword} (กรุณาแจ้งให้ผู้ใช้เปลี่ยนรหัสผ่านทันที)",
                'temp_password' => $tempPassword,
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Admin resetPassword error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการรีเซ็ตรหัสผ่าน'], 500);
        }
    }
}
