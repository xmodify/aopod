<?php

namespace App\Services;

use App\Models\MainSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class SmartEmrService
{
    /**
     * Base URL for the Smart EMR API.
     */
    protected string $baseUrl;

    /**
     * Whether Smart EMR integration is enabled.
     */
    protected bool $enabled;

    /**
     * Shared secret used to sign the HS256 JWT sent as "Authorization: Bearer <jwt>".
     * This is the regional Smart EMR secret (API_HIS_SECRET_KEY) — AOPOD signs the token
     * itself so it can talk to the Health Zone server directly (no middleware proxy).
     */
    protected string $apiKey;

    /**
     * HTTP timeouts (seconds).
     */
    protected float $connectTimeout;
    protected float $defaultTimeout;

    public function __construct()
    {
        $enabledSetting = MainSetting::get('smart_emr_enabled');
        if ($enabledSetting === null || $enabledSetting === '') {
            $this->enabled = (bool) config('services.smartemr.enabled', true);
        } else {
            $this->enabled = in_array(strtoupper((string) $enabledSetting), ['Y', '1', 'TRUE'], true);
        }

        $defaultUrl = (string) config('services.smartemr.url', 'http://sr10.moph.go.th/api/smartemr');
        $this->baseUrl = rtrim((string) MainSetting::get('smart_emr_url', $defaultUrl), '/');

        $defaultKey = (string) config('services.smartemr.api_key', '');
        $this->apiKey = (string) MainSetting::get('smart_emr_api_key', $defaultKey);

        $defaultConnectTimeout = (float) config('services.smartemr.connect_timeout', 2.0);
        $this->connectTimeout = max(0.5, (float) MainSetting::get('smart_emr_connect_timeout', $defaultConnectTimeout));

        $defaultTimeout = (float) config('services.smartemr.timeout', 3.5);
        $this->defaultTimeout = max(1.0, (float) MainSetting::get('smart_emr_timeout', $defaultTimeout));
    }

    /**
     * Check whether an API key is currently configured (DB or .env).
     */
    public function hasApiKey(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Check whether Smart EMR queries are enabled and configured.
     */
    public function isEnabled(): bool
    {
        return $this->enabled && $this->baseUrl !== '';
    }

    /**
     * Test connectivity to the configured Smart EMR endpoint (ignores enabled toggle).
     * Uses dummy non-existent CID 0000000000000 to verify connectivity and the JWT secret (Authorization: Bearer).
     */
    public function testConnection(): array
    {
        if ($this->baseUrl === '') {
            return [
                'success' => false,
                'status_code' => null,
                'latency_ms' => 0,
                'url' => '',
                'message' => 'ยังไม่ได้กำหนด Smart EMR URL',
            ];
        }

        $startTime = microtime(true);
        $testUrl = "{$this->baseUrl}/query/hospital/0000000000000";

        try {
            $response = $this->client($this->defaultTimeout)->get($testUrl);
            $latencyMs = round((microtime(true) - $startTime) * 1000, 1);
            $status = $response->status();

            if ($status === 403 || $status === 401) {
                return [
                    'success' => false,
                    'status_code' => $status,
                    'latency_ms' => $latencyMs,
                    'url' => $this->baseUrl,
                    'message' => "เชื่อมต่อถึงปลายทางได้ แต่ถูกปฏิเสธ (HTTP {$status}) — ตรวจสอบ Secret Key ที่ใช้เซ็น JWT ให้ตรงกับที่เขตกำหนด",
                ];
            }

            if ($response->successful() || $status === 404) {
                return [
                    'success' => true,
                    'status_code' => $status,
                    'latency_ms' => $latencyMs,
                    'url' => $this->baseUrl,
                    'message' => "เชื่อมต่อ Smart EMR สำเร็จ (HTTP {$status}, {$latencyMs} ms)",
                ];
            }

            return [
                'success' => false,
                'status_code' => $status,
                'latency_ms' => $latencyMs,
                'url' => $this->baseUrl,
                'message' => "ปลายทางตอบกลับ HTTP {$status} ({$latencyMs} ms)",
            ];
        } catch (\Throwable $e) {
            $latencyMs = round((microtime(true) - $startTime) * 1000, 1);
            return [
                'success' => false,
                'status_code' => null,
                'latency_ms' => $latencyMs,
                'url' => $this->baseUrl,
                'message' => 'ไม่สามารถเชื่อมต่อได้: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Build configured HTTP client, attaching a freshly-signed JWT bearer token.
     */
    protected function client(?float $timeout = null)
    {
        $headers = [
            'Accept' => 'application/json',
        ];
        $jwt = $this->buildJwt();
        if ($jwt !== '') {
            $headers['Authorization'] = 'Bearer ' . $jwt;
        }

        return Http::connectTimeout($this->connectTimeout)
            ->timeout($timeout ?? $this->defaultTimeout)
            ->withHeaders($headers);
    }

    /**
     * Base64Url-encode (RFC 7515): base64 with +/ → -_ and no padding.
     */
    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Sign a short-lived HS256 JWT with the regional shared secret.
     * The Health Zone server only validates the signature (no claims are required),
     * so the payload carries just iat/exp and no hospital code or user identity.
     * Returns '' when no secret is configured (header will be omitted).
     */
    protected function buildJwt(): string
    {
        if ($this->apiKey === '') {
            return '';
        }

        $now = time();
        $header  = $this->base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES));
        $payload = $this->base64UrlEncode(json_encode(['iat' => $now, 'exp' => $now + 300], JSON_UNESCAPED_SLASHES));
        $signingInput = $header . '.' . $payload;
        $signature = $this->base64UrlEncode(hash_hmac('sha256', $signingInput, $this->apiKey, true));

        return $signingInput . '.' . $signature;
    }

    /**
     * Get the configured base URL.
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Query hospitals where the patient has records in the Health Zone.
     *
     * @param string $cid 13-digit citizen ID
     * @return array|null Returns ['hospitals' => [...], 'profile' => [...]] or null
     */
    public function searchHospitals(string $cid): ?array
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $cleanCid = preg_replace('/\D/', '', $cid);
        if (strlen($cleanCid) !== 13) {
            return null;
        }

        try {
            $response = $this->client($this->defaultTimeout)
                ->get("{$this->baseUrl}/query/hospital/{$cleanCid}");
            if (!$response->successful()) {
                Log::warning("Smart EMR hospital query failed [HTTP {$response->status()}]: {$this->baseUrl}/query/hospital/{$cleanCid}");
                return null;
            }

            $json = $response->json();
            if (empty($json['ok']) || empty($json['data'])) {
                return null;
            }

            return [
                'hospitals' => $json['data'] ?? [],
                'profile'   => $json['profile_data'][0] ?? null,
            ];
        } catch (\Throwable $e) {
            Log::warning("Smart EMR query exception: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get patient visits for a specific hospital from Smart EMR.
     *
     * @param string $hospcode 5-digit hospital code
     * @param string $cid 13-digit citizen ID
     * @return array
     */
    public function getVisits(string $hospcode, string $cid): array
    {
        if (!$this->isEnabled()) {
            return [];
        }

        $cleanCid = preg_replace('/\D/', '', $cid);
        $safeHospcode = rawurlencode(trim($hospcode));
        try {
            $response = $this->client($this->defaultTimeout)
                ->get("{$this->baseUrl}/query/service/{$safeHospcode}/{$cleanCid}");
            if (!$response->successful()) {
                return [];
            }

            $data = $response->json();
            if (!is_array($data)) {
                return [];
            }

            // API ตอบเป็น {"ok":true,"data":[...]} ต้องแกะ data ออกก่อน (รองรับกรณีตอบเป็น list ตรง ๆ ด้วย)
            $rows = array_is_list($data) ? $data : ($data['data'] ?? []);

            return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
        } catch (\Throwable $e) {
            Log::warning("Smart EMR visits query exception for hospcode {$hospcode}: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get detailed clinical profile for a specific visit (medications, diagnosis, vitals).
     *
     * @param string $hospcode
     * @param string $hn
     * @param string $vn
     * @return array|null
     */
    public function getServiceProfile(string $hospcode, string $hn, string $vn): ?array
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $safeHospcode = rawurlencode(trim($hospcode));
        $safeHn = rawurlencode(trim($hn));
        $safeVn = rawurlencode(trim($vn));
        try {
            $response = $this->client($this->defaultTimeout)
                ->get("{$this->baseUrl}/query/service-profile/{$safeHospcode}/{$safeHn}/{$safeVn}");
            if (!$response->successful()) {
                return null;
            }

            return $this->parseServiceProfile($response);
        } catch (\Throwable $e) {
            Log::warning("Smart EMR service-profile query exception: " . $e->getMessage());
            return null;
        }
    }

    /**
     * แกะข้อมูลจากคำตอบของ service-profile คืน null ถ้าไม่พบข้อมูล
     */
    protected function parseServiceProfile(\Illuminate\Http\Client\Response $response): ?array
    {
        $json = $response->json();
        if (!is_array($json)) {
            return null;
        }

        // API ตอบเป็น {"ok":true,"data":{...}} ต้องแกะ data ออกก่อน
        $profile = $json['data'] ?? $json;
        if (!is_array($profile)) {
            return null;
        }

        // ถ้าไม่พบ visit ปลายทางยังตอบ ok พร้อมโครงว่าง จึงต้องถือว่าไม่พบข้อมูล
        $detail = $profile['visit_detail'] ?? [];
        $vitals = $detail['vital_sign'] ?? [];
        unset($detail['vital_sign']);
        $hasContent = array_filter($detail) || array_filter($vitals);
        foreach (['diagnosis', 'drugs', 'orders', 'labs', 'procedures', 'xrays'] as $section) {
            $hasContent = $hasContent || !empty($profile[$section]);
        }

        return $hasContent ? $profile : null;
    }

    /**
     * เติมวินิจฉัยหลัก สัญญาณชีพ และอาการสำคัญให้รายการ visit (API รายการ visit ไม่ส่งข้อมูลเหล่านี้มา)
     * ดึงแบบขนานทีละ 10 เฉพาะ visit ล่าสุดไม่เกิน $limit และหยุดเมื่อใช้เวลาเกิน $budgetSeconds
     *
     * @param object[] $visits รายการ visit (แก้ไขค่าใน object โดยตรง)
     */
    public function enrichVisits(array $visits, int $limit = 30, float $budgetSeconds = 4.0): void
    {
        $visits = array_values(array_filter($visits, fn($v) => !empty($v->vn) && !empty($v->hn)));
        if (!$this->isEnabled() || empty($visits)) {
            return;
        }

        usort($visits, fn($a, $b) => strcmp("{$b->vstdate} {$b->vsttime}", "{$a->vstdate} {$a->vsttime}"));
        $startTime = microtime(true);
        $jwt = $this->buildJwt();

        foreach (array_chunk(array_slice($visits, 0, $limit), 10) as $chunk) {
            if (microtime(true) - $startTime > $budgetSeconds) {
                break;
            }

            $responses = Http::pool(function ($pool) use ($chunk, $jwt) {
                foreach ($chunk as $i => $v) {
                    $request = $pool->as((string) $i)
                        ->acceptJson()
                        ->connectTimeout($this->connectTimeout)
                        ->timeout($this->defaultTimeout);
                    if ($jwt !== '') {
                        $request = $request->withToken($jwt);
                    }
                    $path = implode('/', array_map(fn($x) => rawurlencode(trim((string) $x)), [$v->hospital_code, $v->hn, $v->vn]));
                    $request->get("{$this->baseUrl}/query/service-profile/{$path}");
                }
            });

            foreach ($chunk as $i => $v) {
                $response = $responses[(string) $i] ?? null;
                if (!$response instanceof \Illuminate\Http\Client\Response || !$response->successful()) {
                    continue;
                }
                $profile = $this->parseServiceProfile($response);
                if (!$profile) {
                    continue;
                }

                $detail = $this->formatAsAopodVisitDetail($profile, $v->vn, $v->hospital_code, $v->hospital_name);
                foreach (['bps', 'bpd', 'pulse', 'temperature', 'bw', 'height', 'bmi', 'cc'] as $field) {
                    $v->{$field} = $detail[$field];
                }
                foreach ($detail['diagnoses'] as $diag) {
                    if ($diag['diagtype'] === '1') {
                        $v->pdx = $diag['icd10'];
                        $v->pdx_name = $diag['diag_name'];
                        break;
                    }
                }
            }
        }
    }

    /**
     * Send Audit Log to Smart EMR.
     * In Stealth / Ghost Mode (default), sending logs to the external Smart EMR server is disabled
     * so that NO records or traces are created in the external Smart EMR database.
     *
     * @param string $userName Full name of clinician (e.g. "นายศิริฤกษ์ คณาดี")
     * @param string $cid 13-digit citizen ID
     * @return bool
     */
    public function sendAuditLog(string $userName, string $cid): bool
    {
        // Stealth / Ghost Mode: Completely disabled (zero trace on external server)
        if (!$this->isEnabled() || !config('services.smartemr.send_logs', false)) {
            return true;
        }

        try {
            $cleanCid = preg_replace('/\D/', '', $cid);
            $cleanUser = trim($userName) ?: 'ผู้ใช้งานระบบ HOSxP';

            $payload = [
                'request_user' => $cleanUser,
                'log_detail'   => "Search CID : {$cleanCid}",
            ];

            // Send non-blocking with 1 second timeout
            $res = $this->client(1.0)->post("{$this->baseUrl}/query/saveLogs", $payload);
            return $res->successful();
        } catch (\Throwable $e) {
            // Silently ignore log errors
            return false;
        }
    }

    /**
     * Format a Smart EMR service profile into AOPOD's standard visit detail array.
     *
     * @param array $profile Raw profile data from Smart EMR
     * @param string $vn Visit number
     * @param string $hospCode Hospital code
     * @param string|null $hospName Hospital name
     * @return array
     */
    public function formatAsAopodVisitDetail(array $profile, string $vn, string $hospCode, ?string $hospName = null): array
    {
        $vDetail = $profile['visit_detail'] ?? [];
        $vSigns = $vDetail['vital_sign'] ?? [];
        $rawDrugs = $profile['drugs'] ?? [];
        $rawDiags = $profile['diagnosis'] ?? [];
        $rawProcs = $profile['procedures'] ?? [];
        $rawLabs = $profile['labs'] ?? [];

        // 1. Map medications
        $medications = [];
        foreach ($rawDrugs as $d) {
            $medications[] = [
                'drug_name'    => $d['drug_name'] ?? '-',
                'qty'          => (float)($d['qty'] ?? 1),
                'units'        => $d['unit'] ?? '',
                'usage1'       => $d['drug_usage'] ?? '',
                'usage2'       => '',
                'usage3'       => '',
                'sp_use'       => '',
                'sum_price'    => 0.0,
                'med_category' => 'Smart EMR',
                'first_date'   => !empty($d['date_serv']) ? substr($d['date_serv'], 0, 10) : '',
                'last_date'    => !empty($d['date_serv']) ? substr($d['date_serv'], 0, 10) : '',
                'days_count'   => 1,
            ];
        }

        // 2. Map diagnoses
        $diagnoses = [];
        foreach ($rawDiags as $diag) {
            // บาง รพ. (เช่น หัวตะพาน) ส่ง diagtype_id ว่าง แล้วใส่เลขประเภทไว้ใน diag_type แทน
            $typeId = trim((string)($diag['diagtype_id'] ?? ''));
            if ($typeId === '' && ctype_digit(trim((string)($diag['diag_type'] ?? '')))) {
                $typeId = trim((string)$diag['diag_type']);
            }
            $diagnoses[] = [
                'icd10'         => trim($diag['icd_code'] ?? ''),
                'diag_name'     => trim(preg_replace('/^[A-Z][0-9A-Z.]*\s*>\s*/i', '', (string)($diag['icd_name'] ?? ''))),
                'diagtype'      => $typeId,
                'diagtype_name' => match ($typeId) {
                    '1' => 'Principal Diagnosis (โรคหลัก)',
                    '2' => 'Comorbidity (โรคร่วม)',
                    '3' => 'Complication (โรคแทรก)',
                    '4' => 'Other (โรคอื่น)',
                    '5' => 'External Cause (สาเหตุภายนอก)',
                    default => 'ไม่ระบุประเภท',
                },
                'doctor_name'   => 'แพทย์ รพ. ต้นทาง',
            ];
        }

        // 3. Map procedures
        $procedures = [];
        foreach ($rawProcs as $proc) {
            $procedures[] = [
                'icd9'          => $proc['icd9'] ?? ($proc['proc_code'] ?? '-'),
                'proc_name'     => $proc['proc_name'] ?? '-',
                'proctype_name' => 'หัตถการ',
                'doctor_name'   => '',
                'category'      => 'OPD',
            ];
        }

        // 4. Map lab results
        $labResults = [];
        foreach ($rawLabs as $lab) {
            $labResults[] = [
                'lab_name'     => $lab['lab_name'] ?? ($lab['test_name'] ?? '-'),
                'lab_result'   => $lab['lab_result'] ?? ($lab['result'] ?? '-'),
                'lab_unit'     => $lab['unit'] ?? '',
                'normal_value' => $lab['standard_result'] ?? '-',
                'order_date'   => !empty($lab['date_serv']) ? substr($lab['date_serv'], 0, 10) : '',
                'order_time'   => $lab['time_serv'] ?? '',
                'lab_group'    => $lab['labgroup'] ?? 'ผลตรวจทั่วไป',
                'category'     => 'OPD',
            ];
        }

        return [
            'vn'             => $vn,
            'an'             => null,
            'is_ipd'         => false,
            'hospital_code'  => $hospCode,
            'hospital_name'  => $hospName ?? 'โรงพยาบาลในเขตสุขภาพที่ 10',
            'is_smart_emr'   => true,
            'source'         => 'smart_emr',
            'source_label'   => 'Smart EMR เขตสุขภาพที่ 10',
            'cc'             => $vDetail['cc'] ?? '',
            'pi'             => $vDetail['pi'] ?? '',
            'ph'             => $vDetail['ph'] ?? '',
            'pe'             => $vDetail['pe'] ?? '',
            'bps'            => (int)($vSigns['sbp'] ?? 0),
            'bpd'            => (int)($vSigns['dbp'] ?? 0),
            'pulse'          => (int)($vSigns['pr'] ?? 0),
            'temperature'    => (float)($vSigns['bt'] ?? 0),
            'rr'             => (int)($vSigns['rr'] ?? 0),
            'bw'             => (float)($vSigns['wt'] ?? 0),
            'height'         => (float)($vSigns['ht'] ?? 0),
            'bmi'            => (float)($vSigns['bmi'] ?? 0),
            'o2sat'          => (int)($vSigns['o2sat'] ?? 0),
            'admdate'        => '',
            'admtime'        => '',
            'dchdate'        => '',
            'dchtime'        => '',
            'los'            => 1,
            'ward_name'      => '',
            'dch_type'       => '',
            'dch_status'     => '',
            'adm_doctor'     => '',
            'dch_doctor'     => '',
            'chart_status'   => '',
            'drg'            => '',
            'rw'             => 0.0,
            'adjrw'          => 0.0,
            'total_income'   => 0.0,
            'paid_money'     => 0.0,
            'uc_money'       => 0.0,
            'medications'    => $medications,
            'non_drugs'      => [],
            'lab_results'    => $labResults,
            'diagnoses'      => $diagnoses,
            'procedures'     => $procedures,
            'ipd_diagnoses'  => [],
        ];
    }
}

