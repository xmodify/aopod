<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TmtGpuLookupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * รับข้อมูลพื้นฐาน (Master Data) เฉพาะรายการ Active จาก AOPOD Agent
 * - Upsert โดยไม่ทับค่า Mapping ที่ตั้งไว้ (clinic_code, opoh_drug_code, std_lab_group)
 * - รายการเดิมที่ไม่อยู่ในชุด Active ล่าสุดจะถูกอัปเดต is_active = 'N' แทนการลบทิ้ง
 */
class MasterDataApiController extends Controller
{
    private function resolveHospcode(Request $request): string
    {
        $user = Auth::user();
        if (!$user instanceof \App\Models\Hospital || !$user->is_active || !$user->tokenCan('ingest')) {
            abort(403, 'Unauthorized');
        }
        $hospcode = (string) $user->hospcode;
        abort_if($hospcode === '', 422, 'Missing hospcode');
        return $hospcode;
    }

    private function str(?string $val, int $max): ?string
    {
        if ($val === null) {
            return null;
        }
        $v = trim($val);
        if ($v === '') {
            return null;
        }
        return mb_substr($v, 0, $max);
    }

    private function num(mixed $val): ?float
    {
        if ($val === null || $val === '') {
            return null;
        }
        return is_numeric($val) ? round((float) $val, 2) : null;
    }

    /**
     * POST /api/master/departments
     * รับรายชื่อห้องตรวจ Active จาก kskdepartment -> master_department
     */
    public function ingestDepartments(Request $request)
    {
        $hospcode = $this->resolveHospcode($request);
        if (!Schema::hasTable('master_department')) {
            return response()->json(['status' => 'skipped', 'message' => 'master_department table not migrated yet'], 200);
        }

        $items = $request->input('items', []);
        if (!is_array($items)) {
            return response()->json(['message' => 'items must be an array'], 422);
        }

        $now = now();
        $rows = [];
        $activeCodes = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $depcode = $this->str((string) ($item['depcode'] ?? ''), 20);
            if ($depcode === null) {
                continue;
            }
            $activeCodes[] = $depcode;
            $rows[$depcode] = [
                'hospcode'    => $hospcode,
                'depcode'     => $depcode,
                'depname'     => $this->str((string) ($item['depname'] ?? ''), 255),
                'spclty'      => $this->str($item['spclty'] ?? null, 10),
                'provis_code' => $this->str($item['provis_code'] ?? null, 10),
                'is_active'   => 'Y',
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        $isFullSync = $request->boolean('full_sync', true);

        DB::transaction(function () use ($hospcode, $rows, $activeCodes, $isFullSync, $now) {
            if ($isFullSync && count($activeCodes) > 0) {
                DB::table('master_department')
                    ->where('hospcode', $hospcode)
                    ->whereNotIn('depcode', $activeCodes)
                    ->where('is_active', 'Y')
                    ->update(['is_active' => 'N', 'updated_at' => $now]);
            }

            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('master_department')->upsert(
                    $chunk,
                    ['hospcode', 'depcode'],
                    ['depname', 'spclty', 'provis_code', 'is_active', 'updated_at']
                );
            }
        });

        return response()->json([
            'status'   => 'success',
            'hospcode' => $hospcode,
            'count'    => count($rows),
        ]);
    }

    /**
     * POST /api/master/drugitems
     * รับรายการยา Active จาก drugitems -> master_drugitems
     */
    public function ingestDrugitems(Request $request)
    {
        $hospcode = $this->resolveHospcode($request);
        if (!Schema::hasTable('master_drugitems')) {
            return response()->json(['status' => 'skipped', 'message' => 'master_drugitems table not migrated yet'], 200);
        }

        $items = $request->input('items', []);
        if (!is_array($items)) {
            return response()->json(['message' => 'items must be an array'], 422);
        }

        $now = now();
        $hasGpuCols = Schema::hasColumn('master_drugitems', 'gpu_code') && Schema::hasColumn('master_drugitems', 'gpu_name');
        $gpuService = $hasGpuCols ? app(TmtGpuLookupService::class) : null;
        $rows = [];
        $activeCodes = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $icode = $this->str((string) ($item['icode'] ?? ''), 25);
            if ($icode === null) {
                continue;
            }
            $activeCodes[] = $icode;
            $tmtid = $this->str($item['tmtid'] ?? null, 50);
            $sksCode = $this->str($item['sks_drug_code'] ?? null, 50);
            $row = [
                'hospcode'         => $hospcode,
                'icode'            => $icode,
                'name'             => $this->str($item['name'] ?? null, 255),
                'genericname'      => $this->str($item['genericname'] ?? null, 255),
                'dosageform'       => $this->str($item['dosageform'] ?? null, 100),
                'strength'         => $this->str($item['strength'] ?? null, 150),
                'units'            => $this->str($item['units'] ?? null, 60),
                'packsize'         => $this->str($item['packsize'] ?? null, 50),
                'unitprice'        => $this->num($item['unitprice'] ?? null),
                'unitcost'         => $this->num($item['unitcost'] ?? null),
                'income'           => $this->str($item['income'] ?? null, 10),
                'tmtid'            => $tmtid,
                'did'              => $this->str($item['did'] ?? null, 30),
                'ised'             => $this->str($item['ised'] ?? null, 20),
                'provis_unit_code' => $this->str($item['provis_unit_code'] ?? null, 20),
                'sks_drug_code'    => $sksCode,
                'is_active'        => 'Y',
                'created_at'       => $now,
                'updated_at'       => $now,
            ];
            if ($hasGpuCols && $gpuService) {
                $gpu = $gpuService->resolve($sksCode, $tmtid);
                $row['gpu_code'] = $gpu['gpu_code'];
                $row['gpu_name'] = $gpu['gpu_name'];
            }
            $rows[$icode] = $row;
        }

        $isFullSync = $request->boolean('full_sync', true);
        $updateCols = [
            'name', 'genericname', 'dosageform', 'strength', 'units', 'packsize',
            'unitprice', 'unitcost', 'income', 'tmtid', 'did', 'ised',
            'provis_unit_code', 'sks_drug_code', 'is_active', 'updated_at',
        ];
        if ($hasGpuCols) {
            $updateCols[] = 'gpu_code';
            $updateCols[] = 'gpu_name';
        }

        DB::transaction(function () use ($hospcode, $rows, $activeCodes, $isFullSync, $now, $updateCols) {
            if ($isFullSync && count($activeCodes) > 0) {
                DB::table('master_drugitems')
                    ->where('hospcode', $hospcode)
                    ->whereNotIn('icode', $activeCodes)
                    ->where('is_active', 'Y')
                    ->update(['is_active' => 'N', 'updated_at' => $now]);
            }

            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('master_drugitems')->upsert(
                    $chunk,
                    ['hospcode', 'icode'],
                    $updateCols
                );
            }
        });

        return response()->json([
            'status'   => 'success',
            'hospcode' => $hospcode,
            'count'    => count($rows),
        ]);
    }

    /**
     * POST /api/master/labitems
     * รับรายการ Lab & Lab Profile Active จาก lab_items + lab_items_sub_group -> master_labitems
     */
    public function ingestLabitems(Request $request)
    {
        $hospcode = $this->resolveHospcode($request);
        if (!Schema::hasTable('master_labitems')) {
            return response()->json(['status' => 'skipped', 'message' => 'master_labitems table not migrated yet'], 200);
        }

        $items = $request->input('items', []);
        if (!is_array($items)) {
            return response()->json(['message' => 'items must be an array'], 422);
        }

        $now = now();
        $rows = [];
        $activeByType = ['ITEM' => [], 'PROFILE' => []];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = strtoupper(trim((string) ($item['item_type'] ?? 'ITEM')));
            if (!in_array($type, ['ITEM', 'PROFILE'], true)) {
                $type = 'ITEM';
            }
            $lccode = $this->str((string) ($item['lccode'] ?? ''), 30);
            if ($lccode === null) {
                continue;
            }
            $activeByType[$type][] = $lccode;
            $key = "{$type}|{$lccode}";
            $rows[$key] = [
                'hospcode'       => $hospcode,
                'item_type'      => $type,
                'lccode'         => $lccode,
                'icode'          => $this->str($item['icode'] ?? null, 25),
                'name'           => $this->str($item['name'] ?? null, 255),
                'unit'           => $this->str($item['unit'] ?? null, 60),
                'unitprice'      => $this->num($item['unitprice'] ?? null),
                'lab_group_code' => $this->str($item['lab_group_code'] ?? null, 20),
                'lab_group_name' => $this->str($item['lab_group_name'] ?? null, 150),
                'specimen'       => $this->str($item['specimen'] ?? null, 100),
                'panel'          => $type === 'PROFILE' ? 'Y' : 'N',
                'tmlt'           => $this->str($item['tmlt'] ?? null, 30),
                'loinc'          => $this->str($item['loinc'] ?? null, 30),
                'cscode'         => $this->str($item['cscode'] ?? null, 30),
                'provis_labcode' => $this->str($item['provis_labcode'] ?? null, 30),
                'billgroup'      => $this->str($item['billgroup'] ?? null, 20),
                'is_active'      => 'Y',
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }

        $isFullSync = $request->boolean('full_sync', true);

        DB::transaction(function () use ($hospcode, $rows, $activeByType, $isFullSync, $now) {
            if ($isFullSync) {
                foreach ($activeByType as $type => $codes) {
                    if (count($codes) > 0) {
                        DB::table('master_labitems')
                            ->where('hospcode', $hospcode)
                            ->where('item_type', $type)
                            ->whereNotIn('lccode', $codes)
                            ->where('is_active', 'Y')
                            ->update(['is_active' => 'N', 'updated_at' => $now]);
                    }
                }
            }

            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('master_labitems')->upsert(
                    $chunk,
                    ['hospcode', 'item_type', 'lccode'],
                    [
                        'icode', 'name', 'unit', 'unitprice', 'lab_group_code', 'lab_group_name',
                        'specimen', 'panel', 'tmlt', 'loinc', 'cscode', 'provis_labcode',
                        'billgroup', 'is_active', 'updated_at',
                    ]
                );
            }
        });

        return response()->json([
            'status'   => 'success',
            'hospcode' => $hospcode,
            'count'    => count($rows),
        ]);
    }

    /**
     * POST /api/master/pttypes
     * รับสิทธิการรักษา Active จาก pttype -> master_pttype
     */
    public function ingestPttypes(Request $request)
    {
        $hospcode = $this->resolveHospcode($request);
        if (!Schema::hasTable('master_pttype')) {
            return response()->json(['status' => 'skipped', 'message' => 'master_pttype table not migrated yet'], 200);
        }

        $items = $request->input('items', []);
        if (!is_array($items)) {
            return response()->json(['message' => 'items must be an array'], 422);
        }

        $now = now();
        $rows = [];
        $activeCodes = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $pttype = $this->str((string) ($item['pttype'] ?? ''), 10);
            if ($pttype === null) {
                continue;
            }
            $activeCodes[] = $pttype;
            $rows[$pttype] = [
                'hospcode'        => $hospcode,
                'pttype'          => $pttype,
                'name'            => $this->str($item['name'] ?? null, 255),
                'pcode'           => $this->str($item['pcode'] ?? null, 10),
                'hipdata_code'    => $this->str($item['hipdata_code'] ?? null, 20),
                'nhso_code'       => $this->str($item['nhso_code'] ?? null, 20),
                'pttype_std_code' => $this->str($item['pttype_std_code'] ?? null, 20),
                'provis_code'     => $this->str($item['provis_code'] ?? null, 20),
                'paidst'          => $this->str($item['paidst'] ?? null, 10),
                'is_active'       => 'Y',
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        $isFullSync = $request->boolean('full_sync', true);

        DB::transaction(function () use ($hospcode, $rows, $activeCodes, $isFullSync, $now) {
            if ($isFullSync && count($activeCodes) > 0) {
                DB::table('master_pttype')
                    ->where('hospcode', $hospcode)
                    ->whereNotIn('pttype', $activeCodes)
                    ->where('is_active', 'Y')
                    ->update(['is_active' => 'N', 'updated_at' => $now]);
            }

            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('master_pttype')->upsert(
                    $chunk,
                    ['hospcode', 'pttype'],
                    ['name', 'pcode', 'hipdata_code', 'nhso_code', 'pttype_std_code', 'provis_code', 'paidst', 'is_active', 'updated_at']
                );
            }
        });

        return response()->json([
            'status'   => 'success',
            'hospcode' => $hospcode,
            'count'    => count($rows),
        ]);
    }

    /**
     * POST /api/master/doctors
     * รับรายชื่อแพทย์/ผู้ให้บริการ Active จาก doctor -> master_doctor
     */
    public function ingestDoctors(Request $request)
    {
        $hospcode = $this->resolveHospcode($request);
        if (!Schema::hasTable('master_doctor')) {
            return response()->json(['status' => 'skipped', 'message' => 'master_doctor table not migrated yet'], 200);
        }

        $items = $request->input('items', []);
        if (!is_array($items)) {
            return response()->json(['message' => 'items must be an array'], 422);
        }

        $now = now();
        $rows = [];
        $activeCodes = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $code = $this->str((string) ($item['code'] ?? ''), 20);
            if ($code === null) {
                continue;
            }
            $activeCodes[] = $code;
            $rows[$code] = [
                'hospcode'           => $hospcode,
                'code'               => $code,
                'name'               => $this->str($item['name'] ?? null, 255),
                'pname'              => $this->str($item['pname'] ?? null, 50),
                'fname'              => $this->str($item['fname'] ?? null, 100),
                'lname'              => $this->str($item['lname'] ?? null, 100),
                'cid'                => $this->str($item['cid'] ?? null, 20),
                'licenseno'          => $this->str($item['licenseno'] ?? null, 50),
                'spclty'             => $this->str($item['spclty'] ?? null, 10),
                'position_id'        => $this->str($item['position_id'] ?? null, 20),
                'position_name'      => $this->str($item['position_name'] ?? null, 150),
                'provider_type_code' => $this->str($item['provider_type_code'] ?? null, 20),
                'is_active'          => 'Y',
                'created_at'         => $now,
                'updated_at'         => $now,
            ];
        }

        $isFullSync = $request->boolean('full_sync', true);

        DB::transaction(function () use ($hospcode, $rows, $activeCodes, $isFullSync, $now) {
            if ($isFullSync && count($activeCodes) > 0) {
                DB::table('master_doctor')
                    ->where('hospcode', $hospcode)
                    ->whereNotIn('code', $activeCodes)
                    ->where('is_active', 'Y')
                    ->update(['is_active' => 'N', 'updated_at' => $now]);
            }

            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('master_doctor')->upsert(
                    $chunk,
                    ['hospcode', 'code'],
                    [
                        'name', 'pname', 'fname', 'lname', 'cid', 'licenseno',
                        'spclty', 'position_id', 'position_name', 'provider_type_code',
                        'is_active', 'updated_at',
                    ]
                );
            }
        });

        return response()->json([
            'status'   => 'success',
            'hospcode' => $hospcode,
            'count'    => count($rows),
        ]);
    }
}
