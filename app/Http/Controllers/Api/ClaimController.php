<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ClaimController extends Controller
{
    /**
     * POST /api/claim/opd
     * รับข้อมูลสรุปการเคลมผู้ป่วยนอกรายวัน แยกตาม claim_group จาก H-RiMS
     */
    public function ingestOpd(Request $request)
    {
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'records'               => ['required', 'array', 'min:1'],
            'records.*.vstdate'     => ['required', 'date_format:Y-m-d'],
            'records.*.claim_group' => ['required', 'string', 'max:30'],
            'records.*.visit_total' => ['nullable', 'integer', 'min:0'],
            'records.*.visit_claim' => ['nullable', 'integer', 'min:0'],
            'records.*.inc_total'   => ['nullable', 'numeric', 'min:0'],
            'records.*.inc_claim'   => ['nullable', 'numeric', 'min:0'],
            'records.*.inc_receive' => ['nullable', 'numeric', 'min:0'],
        ]);

        $hospcode = $hospital->hospcode;
        $rows = $validated['records'];

        // กัน payload ซ้ำ key (vstdate + claim_group): อันหลังทับอันแรก
        $byKey = [];
        foreach ($rows as $r) {
            $group = strtolower(trim($r['claim_group']));
            $key = $r['vstdate'] . '|' . $group;
            $r['claim_group'] = $group;
            $byKey[$key] = $r;
        }

        $dates = collect($byKey)->pluck('vstdate')->unique()->values();
        $existing = DB::table('claim_opd')
            ->where('hospcode', $hospcode)
            ->whereIn('vstdate', $dates)
            ->get(['vstdate', 'claim_group']);

        $existingSet = [];
        foreach ($existing as $e) {
            $existingSet[$e->vstdate . '|' . $e->claim_group] = true;
        }

        $now = now();
        $toUpsert = [];
        foreach ($byKey as $row) {
            $toUpsert[] = [
                'hospcode'    => $hospcode,
                'vstdate'     => $row['vstdate'],
                'claim_group' => $row['claim_group'],
                'visit_total' => (int) ($row['visit_total'] ?? 0),
                'visit_claim' => (int) ($row['visit_claim'] ?? 0),
                'inc_total'   => round((float) ($row['inc_total'] ?? 0), 2),
                'inc_claim'   => round((float) ($row['inc_claim'] ?? 0), 2),
                'inc_receive' => round((float) ($row['inc_receive'] ?? 0), 2),
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        $payloadKeys = array_keys($byKey);
        $existingKeys = array_keys($existingSet);
        $created = count(array_diff($payloadKeys, $existingKeys));
        $updated = count(array_intersect($payloadKeys, $existingKeys));

        if (!empty($toUpsert)) {
            DB::beginTransaction();
            try {
                DB::table('claim_opd')->upsert(
                    $toUpsert,
                    ['hospcode', 'vstdate', 'claim_group'],
                    ['visit_total', 'visit_claim', 'inc_total', 'inc_claim', 'inc_receive', 'updated_at']
                );
                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                \Illuminate\Support\Facades\Log::error('Claim ingest error: ' . $e->getMessage());
                return response()->json([
                    'hospcode' => $hospcode,
                    'created'  => 0,
                    'updated'  => 0,
                    'errors'   => [['message' => 'Failed to save claim data']],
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

    /**
     * GET /api/claim/opd
     */
    public function getOpd(Request $request)
    {
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $hospcode = $hospital->hospcode;
        $superHospcodes = ['00025'];
        $startDate = $request->query('start_date') ?? Carbon::now()->subDays(10)->format('Y-m-d');
        $endDate = $request->query('end_date') ?? Carbon::now()->format('Y-m-d');
        $limit = (int) $request->query('limit', 500);

        $query = DB::table('claim_opd');
        if (!in_array($hospcode, $superHospcodes, true)) {
            $query->where('hospcode', $hospcode);
        }
        if ($startDate && $endDate) {
            $query->whereBetween('vstdate', [$startDate, $endDate]);
        }
        if ($request->filled('claim_group')) {
            $query->where('claim_group', strtolower(trim((string) $request->query('claim_group'))));
        }

        $data = $query->orderByDesc('vstdate')->orderBy('claim_group')->limit($limit)->get();

        return response()->json([
            'ok'       => true,
            'hospcode' => $hospcode,
            'super'    => in_array($hospcode, $superHospcodes, true),
            'count'    => $data->count(),
            'data'     => $data,
        ]);
    }

    /**
     * POST /api/claim/ipd
     * รับข้อมูลสรุปการเคลมผู้ป่วยในรายวัน แยกตาม claim_group จาก H-RiMS
     */
    public function ingestIpd(Request $request)
    {
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'records'               => ['required', 'array', 'min:1'],
            'records.*.dchdate'     => ['required', 'date_format:Y-m-d'],
            'records.*.claim_group' => ['required', 'string', 'max:30'],
            'records.*.an_total'    => ['nullable', 'integer', 'min:0'],
            'records.*.an_claim'    => ['nullable', 'integer', 'min:0'],
            'records.*.adjrw_total' => ['nullable', 'numeric', 'min:0'],
            'records.*.adjrw_claim' => ['nullable', 'numeric', 'min:0'],
            'records.*.inc_total'   => ['nullable', 'numeric', 'min:0'],
            'records.*.inc_claim'   => ['nullable', 'numeric', 'min:0'],
            'records.*.inc_receive' => ['nullable', 'numeric', 'min:0'],
        ]);

        $hospcode = $hospital->hospcode;
        $rows = $validated['records'];

        $byKey = [];
        foreach ($rows as $r) {
            $group = strtolower(trim($r['claim_group']));
            $key = $r['dchdate'] . '|' . $group;
            $r['claim_group'] = $group;
            $byKey[$key] = $r;
        }

        $dates = collect($byKey)->pluck('dchdate')->unique()->values();
        $existing = DB::table('claim_ipd')
            ->where('hospcode', $hospcode)
            ->whereIn('dchdate', $dates)
            ->get(['dchdate', 'claim_group']);

        $existingSet = [];
        foreach ($existing as $e) {
            $existingSet[$e->dchdate . '|' . $e->claim_group] = true;
        }

        $now = now();
        $toUpsert = [];
        foreach ($byKey as $row) {
            $toUpsert[] = [
                'hospcode'    => $hospcode,
                'dchdate'     => $row['dchdate'],
                'claim_group' => $row['claim_group'],
                'an_total'    => (int) ($row['an_total'] ?? 0),
                'an_claim'    => (int) ($row['an_claim'] ?? 0),
                'adjrw_total' => round((float) ($row['adjrw_total'] ?? 0), 4),
                'adjrw_claim' => round((float) ($row['adjrw_claim'] ?? 0), 4),
                'inc_total'   => round((float) ($row['inc_total'] ?? 0), 2),
                'inc_claim'   => round((float) ($row['inc_claim'] ?? 0), 2),
                'inc_receive' => round((float) ($row['inc_receive'] ?? 0), 2),
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        $payloadKeys = array_keys($byKey);
        $existingKeys = array_keys($existingSet);
        $created = count(array_diff($payloadKeys, $existingKeys));
        $updated = count(array_intersect($payloadKeys, $existingKeys));

        if (!empty($toUpsert)) {
            DB::beginTransaction();
            try {
                DB::table('claim_ipd')->upsert(
                    $toUpsert,
                    ['hospcode', 'dchdate', 'claim_group'],
                    ['an_total', 'an_claim', 'adjrw_total', 'adjrw_claim', 'inc_total', 'inc_claim', 'inc_receive', 'updated_at']
                );
                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                \Illuminate\Support\Facades\Log::error('Claim ingest error: ' . $e->getMessage());
                return response()->json([
                    'hospcode' => $hospcode,
                    'created'  => 0,
                    'updated'  => 0,
                    'errors'   => [['message' => 'Failed to save claim data']],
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

    /**
     * GET /api/claim/ipd
     */
    public function getIpd(Request $request)
    {
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $hospcode = $hospital->hospcode;
        $superHospcodes = ['00025'];
        $startDate = $request->query('start_date') ?? Carbon::now()->subDays(30)->format('Y-m-d');
        $endDate = $request->query('end_date') ?? Carbon::now()->format('Y-m-d');
        $limit = (int) $request->query('limit', 500);

        $query = DB::table('claim_ipd');
        if (!in_array($hospcode, $superHospcodes, true)) {
            $query->where('hospcode', $hospcode);
        }
        if ($startDate && $endDate) {
            $query->whereBetween('dchdate', [$startDate, $endDate]);
        }
        if ($request->filled('claim_group')) {
            $query->where('claim_group', strtolower(trim((string) $request->query('claim_group'))));
        }

        $data = $query->orderByDesc('dchdate')->orderBy('claim_group')->limit($limit)->get();

        return response()->json([
            'ok'       => true,
            'hospcode' => $hospcode,
            'super'    => in_array($hospcode, $superHospcodes, true),
            'count'    => $data->count(),
            'data'     => $data,
        ]);
    }
}
