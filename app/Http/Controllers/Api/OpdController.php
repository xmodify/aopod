<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Opd;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class OpdController extends Controller
{
    public function opd(Request $request)
    {
        // Auth: อนุญาตเฉพาะ user ที่เป็นโรงพยาบาลและมี ability: ingest
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Validate เฉพาะฟิลด์ที่ต้องใช้ (ฟิลด์เก่าจากตัวส่งรุ่นเดิมที่ไม่ได้อยู่ใน rules จะถูกข้ามอัตโนมัติ)
        $validated = $request->validate([
            'records' => ['required', 'array', 'min:1'],
            'records.*.vstdate' => ['required', 'date_format:Y-m-d'],

            // จำนวน visit (int)
            'records.*.hn_total'                => ['required', 'integer', 'min:0'],
            'records.*.visit_total'             => ['required', 'integer', 'min:0'],
            'records.*.visit_total_op'          => ['required', 'integer', 'min:0'],
            'records.*.visit_total_pp'          => ['required', 'integer', 'min:0'],
            'records.*.visit_endpoint'          => ['required', 'integer', 'min:0'],
            'records.*.visit_ucs_incup'         => ['required', 'integer', 'min:0'],
            'records.*.visit_ucs_inprov'        => ['required', 'integer', 'min:0'],
            'records.*.visit_ucs_outprov'       => ['required', 'integer', 'min:0'],
            'records.*.visit_ofc'               => ['required', 'integer', 'min:0'],
            'records.*.visit_bkk'               => ['required', 'integer', 'min:0'],
            'records.*.visit_bmt'               => ['required', 'integer', 'min:0'],
            'records.*.visit_sss'               => ['required', 'integer', 'min:0'],
            'records.*.visit_lgo'               => ['required', 'integer', 'min:0'],
            'records.*.visit_fss'               => ['required', 'integer', 'min:0'],
            'records.*.visit_stp'               => ['required', 'integer', 'min:0'],
            'records.*.visit_pay'               => ['required', 'integer', 'min:0'],
            'records.*.visit_ucs_healthmed'     => ['nullable', 'integer', 'min:0'],
            'records.*.visit_healthmed'         => ['nullable', 'integer', 'min:0'],
            'records.*.visit_dent'              => ['nullable', 'integer', 'min:0'],
            'records.*.visit_physic'            => ['nullable', 'integer', 'min:0'],
            'records.*.visit_anc'               => ['nullable', 'integer', 'min:0'],
            'records.*.visit_telehealth'        => ['nullable', 'integer', 'min:0'],
            'records.*.visit_moph_oapp_booking' => ['nullable', 'integer', 'min:0'],
            'records.*.visit_moph_oapp'         => ['nullable', 'integer', 'min:0'],

            // รายได้ (float/double)
            'records.*.inc_total'            => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_total'        => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_total'       => ['required', 'numeric', 'min:0'],
            'records.*.inc_ucs_incup'        => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_ucs_incup'    => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_ucs_incup'   => ['required', 'numeric', 'min:0'],
            'records.*.inc_ucs_inprov'       => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_ucs_inprov'   => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_ucs_inprov'  => ['required', 'numeric', 'min:0'],
            'records.*.inc_ucs_outprov'      => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_ucs_outprov'  => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_ucs_outprov' => ['required', 'numeric', 'min:0'],
            'records.*.inc_ofc'              => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_ofc'          => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_ofc'         => ['required', 'numeric', 'min:0'],
            'records.*.inc_bkk'              => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_bkk'          => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_bkk'         => ['required', 'numeric', 'min:0'],
            'records.*.inc_bmt'              => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_bmt'          => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_bmt'         => ['required', 'numeric', 'min:0'],
            'records.*.inc_sss'              => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_sss'          => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_sss'         => ['required', 'numeric', 'min:0'],
            'records.*.inc_lgo'              => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_lgo'          => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_lgo'         => ['required', 'numeric', 'min:0'],
            'records.*.inc_fss'              => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_fss'          => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_fss'         => ['required', 'numeric', 'min:0'],
            'records.*.inc_stp'              => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_stp'          => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_stp'         => ['required', 'numeric', 'min:0'],
            'records.*.inc_pay'              => ['required', 'numeric', 'min:0'],
            'records.*.inc_lab_pay'          => ['required', 'numeric', 'min:0'],
            'records.*.inc_drug_pay'         => ['required', 'numeric', 'min:0'],
        ]);

        $hospcode = $hospital->hospcode;
        $rows = $validated['records'];

        // ---- เตรียมวันที่ทั้งหมดจาก payload ----
        $dates = collect($rows)->pluck('vstdate')->unique()->values();

        // ---- เช็ควันที่ที่มีอยู่แล้วใน DB (ของ hospcode นี้) ----
        $existing = Opd::query()
            ->where('hospcode', $hospcode)
            ->whereIn('vstdate', $dates)
            ->pluck('vstdate')
            ->all();

        $existingSet = [];
        foreach ($existing as $d) {
            if (is_string($d) || is_int($d)) {
                $existingSet[(string)$d] = true;
            }
        }

        // ---- กัน payload ซ้ำวันที่เดียวกัน: อันหลังทับอันแรก ----
        $byDate = [];
        foreach ($rows as $r) {
            $byDate[$r['vstdate']] = $r;
        }

        // ---- แปลงเป็น rows สำหรับ upsert ----
        $now = now();
        $toUpsert = [];
        foreach ($byDate as $vstdate => $row) {
            $toUpsert[] = [
                'hospcode' => $hospcode,
                'vstdate'  => $vstdate,

                // Visits (int)
                'hn_total'                => $row['hn_total'] ?? 0,
                'visit_total'             => $row['visit_total'] ?? 0,
                'visit_total_op'          => $row['visit_total_op'] ?? 0,
                'visit_total_pp'          => $row['visit_total_pp'] ?? 0,
                'visit_endpoint'          => $row['visit_endpoint'] ?? 0,
                'visit_ucs_incup'         => $row['visit_ucs_incup'] ?? 0,
                'visit_ucs_inprov'        => $row['visit_ucs_inprov'] ?? 0,
                'visit_ucs_outprov'       => $row['visit_ucs_outprov'] ?? 0,
                'visit_ofc'               => $row['visit_ofc'] ?? 0,
                'visit_bkk'               => $row['visit_bkk'] ?? 0,
                'visit_bmt'               => $row['visit_bmt'] ?? 0,
                'visit_sss'               => $row['visit_sss'] ?? 0,
                'visit_lgo'               => $row['visit_lgo'] ?? 0,
                'visit_fss'               => $row['visit_fss'] ?? 0,
                'visit_stp'               => $row['visit_stp'] ?? 0,
                'visit_pay'               => $row['visit_pay'] ?? 0,
                'visit_ucs_healthmed'     => $row['visit_ucs_healthmed'] ?? 0,
                'visit_healthmed'         => $row['visit_healthmed'] ?? 0,
                'visit_dent'              => $row['visit_dent'] ?? 0,
                'visit_physic'            => $row['visit_physic'] ?? 0,
                'visit_anc'               => $row['visit_anc'] ?? 0,
                'visit_telehealth'        => $row['visit_telehealth'] ?? 0,
                'visit_moph_oapp_booking' => $row['visit_moph_oapp_booking'] ?? 0,
                'visit_moph_oapp'         => $row['visit_moph_oapp'] ?? 0,

                // Income (float/double)
                'inc_total'            => $row['inc_total'] ?? 0,
                'inc_lab_total'        => $row['inc_lab_total'] ?? 0,
                'inc_drug_total'       => $row['inc_drug_total'] ?? 0,
                'inc_ucs_incup'        => $row['inc_ucs_incup'] ?? 0,
                'inc_lab_ucs_incup'    => $row['inc_lab_ucs_incup'] ?? 0,
                'inc_drug_ucs_incup'   => $row['inc_drug_ucs_incup'] ?? 0,
                'inc_ucs_inprov'       => $row['inc_ucs_inprov'] ?? 0,
                'inc_lab_ucs_inprov'   => $row['inc_lab_ucs_inprov'] ?? 0,
                'inc_drug_ucs_inprov'  => $row['inc_drug_ucs_inprov'] ?? 0,
                'inc_ucs_outprov'      => $row['inc_ucs_outprov'] ?? 0,
                'inc_lab_ucs_outprov'  => $row['inc_lab_ucs_outprov'] ?? 0,
                'inc_drug_ucs_outprov' => $row['inc_drug_ucs_outprov'] ?? 0,
                'inc_ofc'              => $row['inc_ofc'] ?? 0,
                'inc_lab_ofc'          => $row['inc_lab_ofc'] ?? 0,
                'inc_drug_ofc'         => $row['inc_drug_ofc'] ?? 0,
                'inc_bkk'              => $row['inc_bkk'] ?? 0,
                'inc_lab_bkk'          => $row['inc_lab_bkk'] ?? 0,
                'inc_drug_bkk'         => $row['inc_drug_bkk'] ?? 0,
                'inc_bmt'              => $row['inc_bmt'] ?? 0,
                'inc_lab_bmt'          => $row['inc_lab_bmt'] ?? 0,
                'inc_drug_bmt'         => $row['inc_drug_bmt'] ?? 0,
                'inc_sss'              => $row['inc_sss'] ?? 0,
                'inc_lab_sss'          => $row['inc_lab_sss'] ?? 0,
                'inc_drug_sss'         => $row['inc_drug_sss'] ?? 0,
                'inc_lgo'              => $row['inc_lgo'] ?? 0,
                'inc_lab_lgo'          => $row['inc_lab_lgo'] ?? 0,
                'inc_drug_lgo'         => $row['inc_drug_lgo'] ?? 0,
                'inc_fss'              => $row['inc_fss'] ?? 0,
                'inc_lab_fss'          => $row['inc_lab_fss'] ?? 0,
                'inc_drug_fss'         => $row['inc_drug_fss'] ?? 0,
                'inc_stp'              => $row['inc_stp'] ?? 0,
                'inc_lab_stp'          => $row['inc_lab_stp'] ?? 0,
                'inc_drug_stp'         => $row['inc_drug_stp'] ?? 0,
                'inc_pay'              => $row['inc_pay'] ?? 0,
                'inc_lab_pay'          => $row['inc_lab_pay'] ?? 0,
                'inc_drug_pay'         => $row['inc_drug_pay'] ?? 0,

                // timestamps
                'updated_at' => $now,
            ];
        }

        $payloadDates  = array_keys($byDate);
        $existingDates = array_keys($existingSet);
        $created = count(array_diff($payloadDates, $existingDates));
        $updated = count(array_intersect($payloadDates, $existingDates));

        if (!empty($toUpsert)) {
            DB::beginTransaction();
            try {
                DB::table((new Opd())->getTable())->upsert(
                    $toUpsert,
                    ['hospcode', 'vstdate'],
                    [
                        // Visits
                        'hn_total', 'visit_total', 'visit_total_op', 'visit_total_pp',
                        'visit_endpoint', 'visit_ucs_incup', 'visit_ucs_inprov', 'visit_ucs_outprov',
                        'visit_ofc', 'visit_bkk', 'visit_bmt', 'visit_sss', 'visit_lgo', 'visit_fss',
                        'visit_stp', 'visit_pay', 'visit_ucs_healthmed', 'visit_healthmed',
                        'visit_dent', 'visit_physic', 'visit_anc', 'visit_telehealth',
                        'visit_moph_oapp_booking', 'visit_moph_oapp',
                        // Incomes
                        'inc_total', 'inc_lab_total', 'inc_drug_total',
                        'inc_ucs_incup', 'inc_lab_ucs_incup', 'inc_drug_ucs_incup',
                        'inc_ucs_inprov', 'inc_lab_ucs_inprov', 'inc_drug_ucs_inprov',
                        'inc_ucs_outprov', 'inc_lab_ucs_outprov', 'inc_drug_ucs_outprov',
                        'inc_ofc', 'inc_lab_ofc', 'inc_drug_ofc',
                        'inc_bkk', 'inc_lab_bkk', 'inc_drug_bkk',
                        'inc_bmt', 'inc_lab_bmt', 'inc_drug_bmt',
                        'inc_sss', 'inc_lab_sss', 'inc_drug_sss',
                        'inc_lgo', 'inc_lab_lgo', 'inc_drug_lgo',
                        'inc_fss', 'inc_lab_fss', 'inc_drug_fss',
                        'inc_stp', 'inc_lab_stp', 'inc_drug_stp',
                        'inc_pay', 'inc_lab_pay', 'inc_drug_pay',
                        // Timestamp
                        'updated_at',
                    ]
                );

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                \Illuminate\Support\Facades\Log::error('OPD ingest error: ' . $e->getMessage());
                return response()->json([
                    'hospcode' => $hospcode,
                    'created'  => 0,
                    'updated'  => 0,
                    'errors'   => [
                        ['message' => 'Failed to save OPD data']
                    ],
                ], 500);
            }
        }

        return response()->json([
            'hospcode' => $hospcode,
            'created'  => $created,
            'updated'  => $updated,
            'errors'   => [],
        ], 200);
    }

    public function health()
    {
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 403);
        }
        return response()->json(['ok' => true, 'hospcode' => $hospital->hospcode]);
    }

    public function get_opd(Request $request)
    {
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $hospcode = $hospital->hospcode;
        $superHospcodes = ['00025'];

        $start_date = $request->query('start_date') ?? Carbon::now()->subDays(10)->format('Y-m-d');
        $end_date = $request->query('end_date') ?? Carbon::now()->format('Y-m-d');
        $limit = $request->query('limit', 200);

        $query = DB::table('opd');

        if (!in_array($hospcode, $superHospcodes)) {
            $query->where('hospcode', $hospcode);
        }

        if ($start_date && $end_date) {
            $query->whereBetween('vstdate', [$start_date, $end_date]);
        }

        $data = $query->orderBy('vstdate', 'desc')->limit($limit)->get();

        return response()->json([
            'ok' => true,
            'hospcode' => $hospcode,
            'super' => in_array($hospcode, $superHospcodes),
            'count' => $data->count(),
            'data' => $data,
        ]);
    }
}
