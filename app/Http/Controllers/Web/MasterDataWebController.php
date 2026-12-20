<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\TmtGpuLookupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ดูและตรวจสอบข้อมูลพื้นฐาน (Master Data) ของแต่ละโรงพยาบาล
 * รองรับ: drugitems, labitems, pttype, doctor (ส่วน department ใช้หน้าจับคู่คลินิกใน ClinicController)
 */
class MasterDataWebController extends Controller
{
    public function list(Request $request, string $type)
    {
        $hospcode = trim((string) $request->query('hospcode', ''));
        $onlyActive = $request->query('active', 'Y') !== 'ALL';

        return match ($type) {
            'drugitems' => $this->drugitems($hospcode, $onlyActive),
            'labitems'  => $this->labitems($hospcode, $onlyActive),
            'pttype'    => $this->pttype($hospcode, $onlyActive),
            'doctor'    => $this->doctor($hospcode, $onlyActive),
            default     => response()->json(['message' => 'ไม่พบประเภทข้อมูลพื้นฐานที่ระบุ'], 404),
        };
    }

    private function drugitems(string $hospcode, bool $onlyActive)
    {
        if (!Schema::hasTable('master_drugitems')) {
            return response()->json(['message' => 'ยังไม่มีตาราง master_drugitems กรุณากด Upgrade Structure'], 503);
        }

        $hasGpu = Schema::hasColumn('master_drugitems', 'gpu_code');
        if ($hasGpu) {
            $missingGpu = DB::table('master_drugitems')
                ->where('hospcode', $hospcode)
                ->where(fn($w) => $w->whereNull('gpu_code')->orWhere('gpu_code', ''))
                ->where(fn($w) => $w->whereNotNull('sks_drug_code')->where('sks_drug_code', '!=', '')
                    ->orWhere(fn($x) => $x->whereNotNull('tmtid')->where('tmtid', '!=', '')))
                ->exists();
            if ($missingGpu) {
                app(TmtGpuLookupService::class)->backfillMasterDrugitems($hospcode);
            }
        }

        $q = DB::table('master_drugitems')->where('hospcode', $hospcode);
        if ($onlyActive) {
            $q->where('is_active', 'Y');
        }

        $selectCols = [
            'icode', 'name', 'genericname', 'strength', 'dosageform', 'units',
            'unitprice', 'ised', 'tmtid', 'did', 'sks_drug_code',
            'opoh_drug_code', 'is_active', 'updated_at',
        ];
        if ($hasGpu) {
            $selectCols[] = 'gpu_code';
            $selectCols[] = 'gpu_name';
        }

        $rows = $q->orderBy('name')->orderBy('icode')->get($selectCols);

        $opohDrugs = Schema::hasTable('opoh_drugs')
            ? DB::table('opoh_drugs')->where('is_active', 'Y')->orderBy('sort_order')->orderBy('drug_code')->get(
                Schema::hasColumn('opoh_drugs', 'gpu_code')
                    ? ['drug_code', 'drug_name', 'gpu_code', 'gpu_name', 'spclty_code']
                    : ['drug_code', 'drug_name', 'spclty_code']
            )
            : collect();

        $total = $rows->count();
        $withTmt = $rows->filter(fn($r) => !empty($r->tmtid) || !empty($r->sks_drug_code))->count();
        $withGpu = $hasGpu ? $rows->filter(fn($r) => !empty($r->gpu_code))->count() : 0;
        $withOpoh = $rows->filter(fn($r) => !empty($r->opoh_drug_code))->count();

        return response()->json([
            'type'       => 'drugitems',
            'title'      => 'รายการยา (master_drugitems)',
            'opoh_drugs' => $opohDrugs,
            'summary'    => [
                ['label' => 'ทั้งหมด', 'value' => $total, 'color' => 'primary'],
                ['label' => 'มี TMT', 'value' => $withTmt, 'color' => 'success'],
                ['label' => 'แปลง GPU ได้', 'value' => $withGpu, 'color' => 'info'],
                ['label' => 'จับคู่ OPOH', 'value' => $withOpoh, 'color' => 'warning'],
            ],
            'rows' => $rows,
        ]);
    }

    private function labitems(string $hospcode, bool $onlyActive)
    {
        if (!Schema::hasTable('master_labitems')) {
            return response()->json(['message' => 'ยังไม่มีตาราง master_labitems กรุณากด Upgrade Structure'], 503);
        }

        $q = DB::table('master_labitems')->where('hospcode', $hospcode);
        if ($onlyActive) {
            $q->where('is_active', 'Y');
        }

        $rows = $q->orderBy('item_type')->orderBy('lab_group_name')->orderBy('name')->get([
            'item_type', 'lccode', 'icode', 'name', 'unit', 'unitprice',
            'lab_group_name', 'specimen', 'panel', 'tmlt', 'loinc', 'cscode',
            'provis_labcode', 'std_lab_group', 'is_active', 'updated_at',
        ]);

        $total = $rows->count();
        $itemsCount = $rows->where('item_type', 'ITEM')->count();
        $profilesCount = $rows->where('item_type', 'PROFILE')->count();
        $withTmlt = $rows->filter(fn($r) => !empty($r->tmlt))->count();

        return response()->json([
            'type'    => 'labitems',
            'title'   => 'รายการ Lab & Profile (master_labitems)',
            'summary' => [
                ['label' => 'ทั้งหมด', 'value' => $total, 'color' => 'primary'],
                ['label' => 'Lab Item', 'value' => $itemsCount, 'color' => 'info'],
                ['label' => 'Lab Profile', 'value' => $profilesCount, 'color' => 'secondary'],
                ['label' => 'มี TMLT', 'value' => $withTmlt, 'color' => 'success'],
            ],
            'rows' => $rows,
        ]);
    }

    private function pttype(string $hospcode, bool $onlyActive)
    {
        if (!Schema::hasTable('master_pttype')) {
            return response()->json(['message' => 'ยังไม่มีตาราง master_pttype กรุณากด Upgrade Structure'], 503);
        }

        $q = DB::table('master_pttype')->where('hospcode', $hospcode);
        if ($onlyActive) {
            $q->where('is_active', 'Y');
        }

        $rows = $q->orderBy('pttype')->get([
            'pttype', 'name', 'pcode', 'hipdata_code', 'nhso_code',
            'pttype_std_code', 'provis_code', 'paidst', 'is_active', 'updated_at',
        ]);

        $total = $rows->count();
        $withStd = $rows->filter(fn($r) => !empty($r->pttype_std_code))->count();
        $withHip = $rows->filter(fn($r) => !empty($r->hipdata_code))->count();

        return response()->json([
            'type'    => 'pttype',
            'title'   => 'สิทธิการรักษา (master_pttype)',
            'summary' => [
                ['label' => 'ทั้งหมด', 'value' => $total, 'color' => 'primary'],
                ['label' => 'มีรหัสมาตรฐาน 4 หลัก', 'value' => $withStd, 'color' => 'success'],
                ['label' => 'มี Hipdata', 'value' => $withHip, 'color' => 'info'],
            ],
            'rows' => $rows,
        ]);
    }

    private function doctor(string $hospcode, bool $onlyActive)
    {
        if (!Schema::hasTable('master_doctor')) {
            return response()->json(['message' => 'ยังไม่มีตาราง master_doctor กรุณากด Upgrade Structure'], 503);
        }

        $q = DB::table('master_doctor')->where('hospcode', $hospcode);
        if ($onlyActive) {
            $q->where('is_active', 'Y');
        }

        $rows = $q->orderBy('name')->orderBy('code')->get([
            'code', 'name', 'cid', 'licenseno', 'spclty',
            'position_name', 'provider_type_code', 'is_active', 'updated_at',
        ]);

        $total = $rows->count();
        $withLicense = $rows->filter(fn($r) => !empty($r->licenseno))->count();
        $withCid = $rows->filter(fn($r) => strlen((string) $r->cid) === 13)->count();
        $withProvider = $rows->filter(fn($r) => !empty($r->provider_type_code))->count();

        return response()->json([
            'type'    => 'doctor',
            'title'   => 'แพทย์และผู้ให้บริการ (master_doctor)',
            'summary' => [
                ['label' => 'ทั้งหมด', 'value' => $total, 'color' => 'primary'],
                ['label' => 'มีเลข ว./ใบประกอบฯ', 'value' => $withLicense, 'color' => 'success'],
                ['label' => 'มี CID 13 หลัก', 'value' => $withCid, 'color' => 'info'],
                ['label' => 'มี Provider Type', 'value' => $withProvider, 'color' => 'warning'],
            ],
            'rows' => $rows,
        ]);
    }
}
