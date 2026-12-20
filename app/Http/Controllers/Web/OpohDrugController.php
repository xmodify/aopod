<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\TmtGpuLookupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * จัดการบัญชียากลาง OPOH ของจังหวัด (opoh_drugs) และจับคู่รายการยาแต่ละ รพ. (master_drugitems.opoh_drug_code)
 * รองรับภาพรวม Matrix ทั้งจังหวัด, จับคู่ราย รพ./ทุก รพ., ตรวจสอบความตรงกันของรหัส GPU และ Auto-Map ตาม GPU
 */
class OpohDrugController extends Controller
{
    private function ensureTables(): void
    {
        $user = Auth::user();
        abort_unless($user && $user->canManageOpohDrugs(), 403, 'คุณไม่มีสิทธิ์จัดการบัญชียา OPOH');
        abort_unless(
            Schema::hasTable('opoh_drugs') && Schema::hasTable('master_drugitems'),
            503,
            'ยังไม่มีตารางบัญชียา OPOH กรุณากด Upgrade Structure'
        );
    }

    private function shortHospName(string $name, string $hospcode): string
    {
        $clean = trim($name);
        if ($clean === '') {
            return $hospcode;
        }
        $clean = preg_replace('/^โรงพยาบาล/u', 'รพ.', $clean);
        return $clean;
    }

    /**
     * สร้างชื่อยากลาง OPOH แบบ A: Generic Name + ความแรง + หน่วย (ตัด * นำหน้าและค่าว่าง/1 ออก)
     */
    private function buildGenericDrugName(object $r): string
    {
        $cleanVal = function (?string $v): string {
            $s = trim((string) ($v ?? ''));
            $s = preg_replace('/^\*+\s*/u', '', $s);
            $s = preg_replace('/\s+/u', ' ', trim((string) $s));
            if ($s === '' || preg_match('/^[-.]+$/', $s)) {
                return '';
            }
            return $s;
        };

        $base = $cleanVal($r->genericname ?? null);
        if ($base === '') {
            $base = $cleanVal($r->name ?? null);
        }
        if ($base === '') {
            return (string) ($r->icode ?? '');
        }

        $strength = $cleanVal($r->strength ?? null);
        $units = $cleanVal($r->units ?? null);
        if ($units === '1') {
            $units = '';
        }

        $parts = [$base];
        $baseLower = mb_strtolower($base);
        if ($strength !== '' && !str_contains($baseLower, mb_strtolower($strength))) {
            $parts[] = $strength;
        }
        if ($units !== '' && !str_contains(mb_strtolower(implode(' ', $parts)), mb_strtolower($units))) {
            $parts[] = $units;
        }

        return mb_substr(implode(' ', $parts), 0, 255);
    }

    private function getHospitalsList(): array
    {
        $drugHosps = DB::table('master_drugitems')
            ->where('is_active', 'Y')
            ->groupBy('hospcode')
            ->selectRaw('hospcode, COUNT(*) AS drug_cnt')
            ->pluck('drug_cnt', 'hospcode');

        $rows = DB::table('hospitals')
            ->orderBy('hospcode')
            ->get(['hospcode', 'name']);

        $list = [];
        foreach ($rows as $h) {
            $hc = (string) $h->hospcode;
            // ข้ามสำนักงานสาธารณสุขจังหวัด (00xxx) ถ้าไม่มีรายการยา
            if (str_starts_with($hc, '00') && !isset($drugHosps[$hc])) {
                continue;
            }
            $list[] = [
                'hospcode'   => $hc,
                'name'       => (string) $h->name,
                'short_name' => $this->shortHospName((string) $h->name, $hc),
                'drug_cnt'   => (int) ($drugHosps[$hc] ?? 0),
            ];
        }
        return $list;
    }

    private function ensureGpuBackfilled(): void
    {
        if (!Schema::hasColumn('master_drugitems', 'gpu_code')) {
            return;
        }
        $needs = DB::table('master_drugitems')
            ->where('is_active', 'Y')
            ->where(fn($w) => $w->whereNull('gpu_code')->orWhere('gpu_code', ''))
            ->where(fn($w) => $w->whereNotNull('sks_drug_code')->where('sks_drug_code', '!=', '')
                ->orWhere(fn($x) => $x->whereNotNull('tmtid')->where('tmtid', '!=', '')))
            ->exists();
        if ($needs) {
            app(TmtGpuLookupService::class)->backfillMasterDrugitems();
        }
    }

    /**
     * GET /manage/opoh-drugs
     * ภาพรวม Matrix บัญชียา OPOH ทั้งจังหวัด + รายชื่อ รพ. + สาขาเฉพาะทาง + สถานะตรวจ GPU
     */
    public function index()
    {
        $this->ensureTables();
        $this->ensureGpuBackfilled();

        $hasDrugGpu = Schema::hasColumn('master_drugitems', 'gpu_code');
        $hasOpohGpu = Schema::hasColumn('opoh_drugs', 'gpu_code');

        $hospitals = $this->getHospitalsList();
        $hospNameMap = [];
        foreach ($hospitals as $h) {
            $hospNameMap[$h['hospcode']] = $h['short_name'];
        }

        $drugCols = ['drug_code', 'drug_name', 'spclty_code', 'sort_order', 'is_active'];
        if ($hasOpohGpu) {
            $drugCols[] = 'gpu_code';
            $drugCols[] = 'gpu_name';
        }

        $drugs = DB::table('opoh_drugs')
            ->orderBy('sort_order')
            ->orderBy('drug_code')
            ->get($drugCols);

        $mapCols = ['hospcode', 'icode', 'name', 'genericname', 'strength', 'units', 'tmtid', 'sks_drug_code', 'did', 'opoh_drug_code'];
        if ($hasDrugGpu) {
            $mapCols[] = 'gpu_code';
            $mapCols[] = 'gpu_name';
        }

        $mappedRows = DB::table('master_drugitems')
            ->where('is_active', 'Y')
            ->whereNotNull('opoh_drug_code')
            ->where('opoh_drug_code', '!=', '')
            ->orderBy('hospcode')
            ->orderBy('icode')
            ->get($mapCols);

        $byDrug = [];
        foreach ($mappedRows as $r) {
            $byDrug[$r->opoh_drug_code][] = $r;
        }

        // นับจำนวนรายการยาที่ยังไม่จับคู่ OPOH แยกตาม gpu_code เพื่อบอกได้ว่า Auto-Map ได้อีกกี่รายการ
        $unmappedByGpu = [];
        if ($hasDrugGpu) {
            $unmRows = DB::table('master_drugitems')
                ->where('is_active', 'Y')
                ->whereNotNull('gpu_code')
                ->where('gpu_code', '!=', '')
                ->where(fn($w) => $w->whereNull('opoh_drug_code')->orWhere('opoh_drug_code', ''))
                ->groupBy('gpu_code')
                ->selectRaw('gpu_code, COUNT(*) AS item_cnt, COUNT(DISTINCT hospcode) AS hosp_cnt')
                ->get();
            foreach ($unmRows as $u) {
                $unmappedByGpu[$u->gpu_code] = [
                    'item_cnt' => (int) $u->item_cnt,
                    'hosp_cnt' => (int) $u->hosp_cnt,
                ];
            }
        }

        $specialties = Schema::hasTable('opoh_specialties')
            ? DB::table('opoh_specialties')->orderBy('sort_order')->orderBy('spclty_code')->get(['spclty_code', 'name', 'color'])
            : collect();
        $specMap = $specialties->keyBy('spclty_code');

        $summary = [
            'total'    => $drugs->count(),
            'match'    => 0,
            'mismatch' => 0,
            'partial'  => 0,
            'no_gpu'   => 0,
            'unmapped' => 0,
        ];

        $result = $drugs->map(function ($d) use ($byDrug, $specMap, $hospNameMap, $unmappedByGpu, $hasOpohGpu, $hasDrugGpu, &$summary) {
            $items = $byDrug[$d->drug_code] ?? [];
            $sp = $d->spclty_code ? ($specMap[$d->spclty_code] ?? null) : null;
            $expectedGpu = $hasOpohGpu ? trim((string) ($d->gpu_code ?? '')) : '';
            $expectedGpuName = $hasOpohGpu ? ($d->gpu_name ?? null) : null;

            $byHosp = [];
            $gpuGroups = [];
            $missingGpuCnt = 0;

            foreach ($items as $it) {
                $hc = (string) $it->hospcode;
                $gCode = $hasDrugGpu ? trim((string) ($it->gpu_code ?? '')) : '';
                $gName = $hasDrugGpu ? ($it->gpu_name ?? null) : null;

                $byHosp[$hc][] = [
                    'icode'         => $it->icode,
                    'name'          => $it->name,
                    'genericname'   => $it->genericname,
                    'strength'      => $it->strength,
                    'units'         => $it->units,
                    'tmtid'         => $it->tmtid,
                    'sks_drug_code' => $it->sks_drug_code,
                    'gpu_code'      => $gCode ?: null,
                    'gpu_name'      => $gName,
                ];

                if ($gCode === '') {
                    $missingGpuCnt++;
                } else {
                    if (!isset($gpuGroups[$gCode])) {
                        $gpuGroups[$gCode] = [
                            'gpu_code'  => $gCode,
                            'gpu_name'  => $gName,
                            'count'     => 0,
                            'hospitals' => [],
                        ];
                    }
                    $gpuGroups[$gCode]['count']++;
                    $hLabel = $hospNameMap[$hc] ?? $hc;
                    if (!in_array($hLabel, $gpuGroups[$gCode]['hospitals'], true)) {
                        $gpuGroups[$gCode]['hospitals'][] = $hLabel;
                    }
                }
            }

            $itemCnt = count($items);
            $hospCnt = count($byHosp);
            $distinctGpus = array_map('strval', array_keys($gpuGroups));

            // คำนวณสถานะตรวจความตรงกันของ GPU
            if ($itemCnt === 0) {
                $gpuStatus = 'unmapped';
                $gpuLabel = 'ยังไม่จับคู่';
            } elseif (count($distinctGpus) === 0) {
                $gpuStatus = 'no_gpu';
                $gpuLabel = 'ไม่มีรหัส GPU';
            } elseif (
                count($distinctGpus) > 1
                || ($expectedGpu !== '' && !in_array($expectedGpu, $distinctGpus, true))
            ) {
                $gpuStatus = 'mismatch';
                if (count($distinctGpus) > 1) {
                    $gpuLabel = 'GPU ต่างกัน (' . count($distinctGpus) . ' กลุ่ม)';
                } else {
                    $gpuLabel = 'ไม่ตรง GPU กลาง';
                }
            } elseif ($missingGpuCnt > 0) {
                $gpuStatus = 'partial';
                $gpuLabel = 'ตรงกัน ' . ($itemCnt - $missingGpuCnt) . '/' . $itemCnt . ' (ขาด GPU ' . $missingGpuCnt . ')';
            } else {
                $gpuStatus = 'match';
                $gpuLabel = 'ตรงกัน ' . $itemCnt . '/' . $itemCnt;
            }

            // ระบุสถานะรายชิ้นในแต่ละ รพ. เพื่อลงสีชิป (match / mismatch / no_gpu)
            $majorityGpu = $expectedGpu !== ''
                ? $expectedGpu
                : (count($distinctGpus) === 1 ? $distinctGpus[0] : '');

            foreach ($byHosp as $hc => &$hItems) {
                foreach ($hItems as &$hi) {
                    if (empty($hi['gpu_code'])) {
                        $hi['gpu_state'] = 'no_gpu';
                    } elseif ($majorityGpu !== '' && $hi['gpu_code'] === $majorityGpu) {
                        $hi['gpu_state'] = 'match';
                    } else {
                        $hi['gpu_state'] = 'mismatch';
                    }
                }
                unset($hi);
            }
            unset($hItems);

            $summary[$gpuStatus]++;

            $autoMatch = ($expectedGpu !== '' && isset($unmappedByGpu[$expectedGpu]))
                ? $unmappedByGpu[$expectedGpu]
                : ['item_cnt' => 0, 'hosp_cnt' => 0];

            return [
                'drug_code'            => $d->drug_code,
                'drug_name'            => $d->drug_name,
                'gpu_code'             => $expectedGpu ?: null,
                'gpu_name'             => $expectedGpuName,
                'spclty_code'          => $d->spclty_code,
                'spclty_name'          => $sp->name ?? null,
                'spclty_color'         => $sp->color ?? '#64748b',
                'sort_order'           => (int) $d->sort_order,
                'is_active'            => $d->is_active,
                'hosp_cnt'             => $hospCnt,
                'item_cnt'             => $itemCnt,
                'by_hosp'              => $byHosp,
                'gpu_status'           => $gpuStatus,
                'gpu_label'            => $gpuLabel,
                'gpu_groups'           => array_values($gpuGroups),
                'auto_match_item_cnt'  => $autoMatch['item_cnt'],
                'auto_match_hosp_cnt'  => $autoMatch['hosp_cnt'],
            ];
        })->values();

        return response()->json([
            'hospitals'   => $hospitals,
            'drugs'       => $result,
            'specialties' => $specialties,
            'summary'     => $summary,
        ]);
    }

    /**
     * GET /manage/opoh-drugs/suggest?q=...&hospcode=...
     * แนะนำชื่อยาจาก master_drugitems พร้อมระบุชัดเจนว่ามาจาก รพ. ไหน, icode, GPU และมีกี่ รพ. ที่ GPU ตรงกัน
     */
    public function suggestNames(Request $request)
    {
        $this->ensureTables();
        $q = trim((string) $request->query('q', ''));
        $hospcode = trim((string) $request->query('hospcode', ''));
        $hasGpu = Schema::hasColumn('master_drugitems', 'gpu_code');

        $query = DB::table('master_drugitems as m')
            ->leftJoin('hospitals as h', 'h.hospcode', '=', 'm.hospcode')
            ->where('m.is_active', 'Y');

        if ($hospcode !== '' && $hospcode !== 'ALL') {
            $query->where('m.hospcode', $hospcode);
        }

        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($w) use ($like, $hasGpu) {
                $w->where('m.name', 'like', $like)
                    ->orWhere('m.genericname', 'like', $like)
                    ->orWhere('m.icode', 'like', $like)
                    ->orWhere('m.tmtid', 'like', $like)
                    ->orWhere('m.sks_drug_code', 'like', $like)
                    ->orWhere('m.did', 'like', $like);
                if ($hasGpu) {
                    $w->orWhere('m.gpu_code', 'like', $like)
                        ->orWhere('m.gpu_name', 'like', $like);
                }
            });
        }

        $select = [
            'm.hospcode', 'h.name as hosp_name', 'm.icode', 'm.name', 'm.genericname',
            'm.strength', 'm.units', 'm.tmtid', 'm.sks_drug_code', 'm.opoh_drug_code',
        ];
        if ($hasGpu) {
            $select[] = 'm.gpu_code';
            $select[] = 'm.gpu_name';
        }

        if ($hasGpu) {
            $query->orderByRaw("CASE WHEN m.gpu_code IS NOT NULL AND m.gpu_code != '' THEN 0 ELSE 1 END");
        }
        $rows = $query
            ->orderBy('m.name')
            ->orderBy('m.hospcode')
            ->limit(25)
            ->get($select);

        // นับจำนวน รพ. ที่มี GPU เดียวกันทั้งจังหวัด
        $gpuCounts = [];
        if ($hasGpu) {
            $gCodes = $rows->pluck('gpu_code')->filter()->unique()->values()->all();
            if (!empty($gCodes)) {
                $gpuCounts = DB::table('master_drugitems')
                    ->where('is_active', 'Y')
                    ->whereIn('gpu_code', $gCodes)
                    ->groupBy('gpu_code')
                    ->selectRaw('gpu_code, COUNT(DISTINCT hospcode) AS hosp_cnt')
                    ->pluck('hosp_cnt', 'gpu_code')
                    ->all();
            }
        }

        $items = $rows->map(function ($r) use ($gpuCounts, $hasGpu) {
            $parts = array_filter([
                trim((string) ($r->name ?? '')),
                trim((string) ($r->strength ?? '')),
                trim((string) ($r->units ?? '')),
            ], fn($x) => $x !== '');
            $gpuCode = $hasGpu ? ($r->gpu_code ?: null) : null;
            return [
                'hospcode'       => $r->hospcode,
                'hosp_name'      => $this->shortHospName((string) ($r->hosp_name ?? ''), (string) $r->hospcode),
                'icode'          => $r->icode,
                'name'           => $r->name,
                'genericname'    => $r->genericname,
                'strength'       => $r->strength,
                'units'          => $r->units,
                'label'          => implode(' ', $parts) ?: (string) $r->icode,
                'generic_label'  => $this->buildGenericDrugName($r),
                'tmtid'          => $r->tmtid,
                'sks_drug_code'  => $r->sks_drug_code,
                'gpu_code'       => $gpuCode,
                'gpu_name'       => $hasGpu ? ($r->gpu_name ?: null) : null,
                'gpu_hosp_cnt'   => $gpuCode ? (int) ($gpuCounts[$gpuCode] ?? 1) : 0,
                'opoh_drug_code' => $r->opoh_drug_code,
            ];
        })->values();

        return response()->json(['items' => $items]);
    }

    /**
     * GET /manage/opoh-drugs/hospital-drugs
     * ค้นหาและจับคู่รายการยา master_drugitems เลือกดูราย รพ. หรือ ทุก รพ. พร้อมกัน
     */
    public function hospitalDrugs(Request $request)
    {
        $this->ensureTables();
        $this->ensureGpuBackfilled();

        $hospcode = trim((string) $request->query('hospcode', 'ALL'));
        $q = trim((string) $request->query('q', ''));
        $opohFilter = strtoupper(trim((string) $request->query('opoh_filter', 'ALL')));
        $focusDrugCode = trim((string) $request->query('focus_drug_code', ''));
        $onlyActive = $request->query('active', 'Y') !== 'ALL';

        $hasDrugGpu = Schema::hasColumn('master_drugitems', 'gpu_code');
        $hasOpohGpu = Schema::hasColumn('opoh_drugs', 'gpu_code');

        $opohDrugCols = ['drug_code', 'drug_name', 'spclty_code'];
        if ($hasOpohGpu) {
            $opohDrugCols[] = 'gpu_code';
            $opohDrugCols[] = 'gpu_name';
        }
        $opohDrugs = DB::table('opoh_drugs')
            ->where('is_active', 'Y')
            ->orderBy('sort_order')
            ->orderBy('drug_code')
            ->get($opohDrugCols);
        $opohMap = $opohDrugs->keyBy('drug_code');

        $focusDrug = $focusDrugCode !== '' ? ($opohMap[$focusDrugCode] ?? null) : null;
        $focusGpu = ($focusDrug && $hasOpohGpu) ? trim((string) ($focusDrug->gpu_code ?? '')) : '';

        $query = DB::table('master_drugitems as m')
            ->leftJoin('hospitals as h', 'h.hospcode', '=', 'm.hospcode');

        if ($onlyActive) {
            $query->where('m.is_active', 'Y');
        }
        if ($hospcode !== '' && $hospcode !== 'ALL') {
            $query->where('m.hospcode', $hospcode);
        }

        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($w) use ($like, $hasDrugGpu) {
                $w->where('m.icode', 'like', $like)
                    ->orWhere('m.name', 'like', $like)
                    ->orWhere('m.genericname', 'like', $like)
                    ->orWhere('m.strength', 'like', $like)
                    ->orWhere('m.tmtid', 'like', $like)
                    ->orWhere('m.sks_drug_code', 'like', $like)
                    ->orWhere('m.did', 'like', $like)
                    ->orWhere('h.name', 'like', $like);
                if ($hasDrugGpu) {
                    $w->orWhere('m.gpu_code', 'like', $like)
                        ->orWhere('m.gpu_name', 'like', $like);
                }
            });
        }

        if ($opohFilter === 'MAPPED') {
            $query->whereNotNull('m.opoh_drug_code')->where('m.opoh_drug_code', '!=', '');
        } elseif ($opohFilter === 'UNMAPPED') {
            $query->where(fn($w) => $w->whereNull('m.opoh_drug_code')->orWhere('m.opoh_drug_code', ''));
        } elseif ($opohFilter === 'FOCUS_DRUG' && $focusDrugCode !== '') {
            $query->where(function ($w) use ($focusDrugCode, $focusGpu, $hasDrugGpu) {
                $w->where('m.opoh_drug_code', $focusDrugCode);
                if ($focusGpu !== '' && $hasDrugGpu) {
                    $w->orWhere('m.gpu_code', $focusGpu);
                }
            });
        } elseif ($opohFilter === 'GPU_MISMATCH' && $hasDrugGpu && $hasOpohGpu) {
            $query->join('opoh_drugs as od', 'od.drug_code', '=', 'm.opoh_drug_code')
                ->whereNotNull('od.gpu_code')->where('od.gpu_code', '!=', '')
                ->where(function ($w) {
                    $w->whereNull('m.gpu_code')
                        ->orWhere('m.gpu_code', '')
                        ->orWhereColumn('m.gpu_code', '!=', 'od.gpu_code');
                });
        }

        $totalMatched = (clone $query)->count();
        $limit = ($hospcode !== '' && $hospcode !== 'ALL') ? 1500 : ($q !== '' || $opohFilter !== 'ALL' ? 800 : 300);

        $select = [
            'm.hospcode', 'h.name as hosp_name', 'm.icode', 'm.name', 'm.genericname',
            'm.strength', 'm.units', 'm.unitprice', 'm.ised', 'm.tmtid', 'm.sks_drug_code',
            'm.did', 'm.opoh_drug_code', 'm.is_active',
        ];
        if ($hasDrugGpu) {
            $select[] = 'm.gpu_code';
            $select[] = 'm.gpu_name';
        }

        // ถ้ามี focus_drug_code ให้เรียงรายการที่จับคู่แล้วหรือ GPU ตรงกับยาเป้าหมายขึ้นมาบนสุด
        if ($focusDrugCode !== '') {
            $query->orderByRaw('CASE WHEN m.opoh_drug_code = ? THEN 0 ELSE 1 END', [$focusDrugCode]);
            if ($focusGpu !== '' && $hasDrugGpu) {
                $query->orderByRaw('CASE WHEN m.gpu_code = ? THEN 0 ELSE 1 END', [$focusGpu]);
            }
        }

        $rows = $query
            ->orderBy('m.hospcode')
            ->orderBy('m.name')
            ->orderBy('m.icode')
            ->limit($limit)
            ->get($select);

        // คำนวณ GPU หลักของแต่ละ opoh_drug_code เพื่อตรวจความตรงกันแม้ไม่ได้ตั้ง gpu_code กลาง
        $mappedGpuCounts = [];
        if ($hasDrugGpu) {
            $mgRows = DB::table('master_drugitems')
                ->where('is_active', 'Y')
                ->whereNotNull('opoh_drug_code')->where('opoh_drug_code', '!=', '')
                ->whereNotNull('gpu_code')->where('gpu_code', '!=', '')
                ->groupBy('opoh_drug_code', 'gpu_code')
                ->selectRaw('opoh_drug_code, gpu_code, COUNT(*) AS cnt')
                ->get();
            foreach ($mgRows as $mg) {
                $mappedGpuCounts[$mg->opoh_drug_code][$mg->gpu_code] = (int) $mg->cnt;
            }
        }

        $formatted = $rows->map(function ($r) use ($opohMap, $mappedGpuCounts, $hasDrugGpu, $hasOpohGpu, $focusGpu) {
            $gCode = $hasDrugGpu ? trim((string) ($r->gpu_code ?? '')) : '';
            $opohCode = trim((string) ($r->opoh_drug_code ?? ''));
            $opohObj = $opohCode !== '' ? ($opohMap[$opohCode] ?? null) : null;
            $expectedGpu = ($opohObj && $hasOpohGpu) ? trim((string) ($opohObj->gpu_code ?? '')) : '';

            $gpuCheck = 'none';
            if ($opohCode !== '') {
                if ($gCode === '') {
                    $gpuCheck = 'no_gpu';
                } elseif ($expectedGpu !== '') {
                    $gpuCheck = ($gCode === $expectedGpu) ? 'match' : 'mismatch';
                } else {
                    $grp = $mappedGpuCounts[$opohCode] ?? [];
                    $gpuCheck = count($grp) <= 1 ? 'match' : 'mismatch';
                }
            } elseif ($focusGpu !== '' && $gCode !== '' && $gCode === $focusGpu) {
                $gpuCheck = 'suggested';
            }

            return [
                'hospcode'          => $r->hospcode,
                'hosp_name'         => $this->shortHospName((string) ($r->hosp_name ?? ''), (string) $r->hospcode),
                'icode'             => $r->icode,
                'name'              => $r->name,
                'genericname'       => $r->genericname,
                'strength'          => $r->strength,
                'units'             => $r->units,
                'unitprice'         => $r->unitprice,
                'ised'              => $r->ised,
                'tmtid'             => $r->tmtid,
                'sks_drug_code'     => $r->sks_drug_code,
                'gpu_code'          => $gCode ?: null,
                'gpu_name'          => $hasDrugGpu ? ($r->gpu_name ?: null) : null,
                'did'               => $r->did,
                'opoh_drug_code'    => $opohCode ?: null,
                'opoh_drug_name'    => $opohObj->drug_name ?? null,
                'opoh_expected_gpu' => $expectedGpu ?: null,
                'gpu_check'         => $gpuCheck,
                'is_active'         => $r->is_active,
            ];
        })->values();

        return response()->json([
            'rows'          => $formatted,
            'total_matched' => $totalMatched,
            'truncated'     => $totalMatched > $limit,
            'limit'         => $limit,
            'opoh_drugs'    => $opohDrugs,
        ]);
    }

    /** เพิ่มรายการยากลาง OPOH ใหม่ (+ รองรับ Auto-Map ตาม GPU หรือจับคู่ รพ. ต้นทางทันที) */
    public function store(Request $request)
    {
        $this->ensureTables();
        $data = $request->validate([
            'drug_name'        => ['required', 'string', 'max:255'],
            'spclty_code'      => ['nullable', 'string', 'max:10'],
            'gpu_code'         => ['nullable', 'string', 'max:20'],
            'gpu_name'         => ['nullable', 'string', 'max:255'],
            'auto_map_gpu'     => ['nullable', 'boolean'],
            'initial_hospcode' => ['nullable', 'string', 'max:10'],
            'initial_icode'    => ['nullable', 'string', 'max:25'],
        ]);

        $name = trim($data['drug_name']);
        $spclty = isset($data['spclty_code']) && trim((string) $data['spclty_code']) !== ''
            ? trim((string) $data['spclty_code'])
            : null;
        $gpuCode = isset($data['gpu_code']) && trim((string) $data['gpu_code']) !== ''
            ? trim((string) $data['gpu_code'])
            : null;
        $gpuName = isset($data['gpu_name']) && trim((string) $data['gpu_name']) !== ''
            ? trim((string) $data['gpu_name'])
            : ($gpuCode ? app(TmtGpuLookupService::class)->getGpuName($gpuCode) : null);

        $dup = DB::table('opoh_drugs')->where('drug_name', $name)->exists();
        if ($dup) {
            return response()->json(['message' => 'มีชื่อยา OPOH นี้อยู่แล้วในระบบ'], 422);
        }

        $maxNum = DB::table('opoh_drugs')
            ->pluck('drug_code')
            ->map(fn($c) => preg_match('/^D(\d+)$/', (string) $c, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        $code = 'D' . str_pad((string) ($maxNum + 1), 3, '0', STR_PAD_LEFT);
        $nextOrder = ((int) DB::table('opoh_drugs')->max('sort_order')) + 1;

        $insert = [
            'drug_code'   => $code,
            'drug_name'   => $name,
            'spclty_code' => $spclty,
            'sort_order'  => $nextOrder,
            'is_active'   => 'Y',
            'created_at'  => now(),
            'updated_at'  => now(),
        ];
        if (Schema::hasColumn('opoh_drugs', 'gpu_code')) {
            $insert['gpu_code'] = $gpuCode;
            $insert['gpu_name'] = $gpuName;
        }

        DB::table('opoh_drugs')->insert($insert);

        $mappedCount = 0;
        if (!empty($data['initial_hospcode']) && !empty($data['initial_icode'])) {
            $mappedCount += DB::table('master_drugitems')
                ->where('hospcode', trim((string) $data['initial_hospcode']))
                ->where('icode', trim((string) $data['initial_icode']))
                ->update(['opoh_drug_code' => $code, 'updated_at' => now()]);
        }

        if (!empty($data['auto_map_gpu']) && $gpuCode !== null && Schema::hasColumn('master_drugitems', 'gpu_code')) {
            $mappedCount += DB::table('master_drugitems')
                ->where('is_active', 'Y')
                ->where('gpu_code', $gpuCode)
                ->where(fn($w) => $w->whereNull('opoh_drug_code')->orWhere('opoh_drug_code', ''))
                ->update(['opoh_drug_code' => $code, 'updated_at' => now()]);
        }

        return response()->json([
            'status'       => 'success',
            'drug_code'    => $code,
            'mapped_count' => $mappedCount,
            'message'      => $mappedCount > 0
                ? "เพิ่มยา OPOH ({$code}) และจับคู่อัตโนมัติแล้ว {$mappedCount} รายการ"
                : "เพิ่มยา OPOH ({$code}) เรียบร้อย",
        ], 201);
    }

    /** แก้ไขชื่อยา / สาขา / GPU กลางของยา OPOH */
    public function update(Request $request, string $code)
    {
        $this->ensureTables();
        abort_unless(DB::table('opoh_drugs')->where('drug_code', $code)->exists(), 404, 'ไม่พบรายการยา OPOH');

        $data = $request->validate([
            'drug_name'   => ['required', 'string', 'max:255'],
            'spclty_code' => ['nullable', 'string', 'max:10'],
            'gpu_code'    => ['nullable', 'string', 'max:20'],
            'gpu_name'    => ['nullable', 'string', 'max:255'],
        ]);

        $name = trim($data['drug_name']);
        $spclty = isset($data['spclty_code']) && trim((string) $data['spclty_code']) !== ''
            ? trim((string) $data['spclty_code'])
            : null;
        $gpuCode = isset($data['gpu_code']) && trim((string) $data['gpu_code']) !== ''
            ? trim((string) $data['gpu_code'])
            : null;
        $gpuName = isset($data['gpu_name']) && trim((string) $data['gpu_name']) !== ''
            ? trim((string) $data['gpu_name'])
            : ($gpuCode ? app(TmtGpuLookupService::class)->getGpuName($gpuCode) : null);

        $dup = DB::table('opoh_drugs')
            ->where('drug_name', $name)
            ->where('drug_code', '!=', $code)
            ->exists();
        if ($dup) {
            return response()->json(['message' => 'มีชื่อยา OPOH นี้อยู่แล้วในระบบ'], 422);
        }

        $upd = [
            'drug_name'   => $name,
            'spclty_code' => $spclty,
            'updated_at'  => now(),
        ];
        if (Schema::hasColumn('opoh_drugs', 'gpu_code')) {
            $upd['gpu_code'] = $gpuCode;
            $upd['gpu_name'] = $gpuName;
        }

        DB::table('opoh_drugs')->where('drug_code', $code)->update($upd);

        return response()->json(['status' => 'success']);
    }

    /** POST /manage/opoh-drugs/{code}/auto-map-gpu — จับคู่อัตโนมัติทุกรายการที่ยังว่างและมี GPU ตรงกัน */
    public function autoMapByGpu(string $code)
    {
        $this->ensureTables();
        abort_unless(Schema::hasColumn('opoh_drugs', 'gpu_code') && Schema::hasColumn('master_drugitems', 'gpu_code'), 503, 'ยังไม่มีคอลัมน์ GPU กรุณากด Upgrade Structure');

        $drug = DB::table('opoh_drugs')->where('drug_code', $code)->first();
        abort_unless($drug, 404, 'ไม่พบรายการยา OPOH');

        $gpuCode = trim((string) ($drug->gpu_code ?? ''));
        if ($gpuCode === '') {
            return response()->json(['message' => 'รายการยานี้ยังไม่ได้กำหนดรหัส GPU กลาง'], 422);
        }

        $this->ensureGpuBackfilled();

        $matched = DB::table('master_drugitems')
            ->where('is_active', 'Y')
            ->where('gpu_code', $gpuCode)
            ->where(fn($w) => $w->whereNull('opoh_drug_code')->orWhere('opoh_drug_code', ''))
            ->get(['hospcode', 'icode']);

        if ($matched->isEmpty()) {
            return response()->json([
                'status'       => 'success',
                'mapped_count' => 0,
                'message'      => 'ไม่พบรายการยาที่ยังไม่จับคู่ซึ่งมี GPU ' . $gpuCode . ' เพิ่มเติม',
            ]);
        }

        $count = DB::table('master_drugitems')
            ->where('is_active', 'Y')
            ->where('gpu_code', $gpuCode)
            ->where(fn($w) => $w->whereNull('opoh_drug_code')->orWhere('opoh_drug_code', ''))
            ->update(['opoh_drug_code' => $code, 'updated_at' => now()]);

        $hospCnt = $matched->pluck('hospcode')->unique()->count();

        return response()->json([
            'status'       => 'success',
            'mapped_count' => $count,
            'hosp_count'   => $hospCnt,
            'message'      => "จับคู่อัตโนมัติตาม GPU {$gpuCode} สำเร็จ {$count} รายการ ({$hospCnt} รพ.)",
        ]);
    }

    /** ลบรายการยากลาง OPOH พร้อมล้างค่า opoh_drug_code ใน master_drugitems */
    public function destroy(string $code)
    {
        $this->ensureTables();
        abort_unless(DB::table('opoh_drugs')->where('drug_code', $code)->exists(), 404, 'ไม่พบรายการยา OPOH');

        DB::transaction(function () use ($code) {
            DB::table('master_drugitems')
                ->where('opoh_drug_code', $code)
                ->update(['opoh_drug_code' => null, 'updated_at' => now()]);
            DB::table('opoh_drugs')->where('drug_code', $code)->delete();
        });

        return response()->json(['status' => 'success']);
    }

    /**
     * บันทึกการจับคู่ opoh_drug_code (รองรับทั้งแบบระบุ hospcode เดียว และแบบหลาย รพ. ในครั้งเดียว)
     */
    public function saveMappings(Request $request)
    {
        $this->ensureTables();
        $validCodes = DB::table('opoh_drugs')->pluck('drug_code')->all();

        $data = $request->validate([
            'hospcode'               => ['nullable', 'string', 'max:10'],
            'items'                  => ['required', 'array', 'max:2000'],
            'items.*.hospcode'       => ['nullable', 'string', 'max:10'],
            'items.*.icode'          => ['required', 'string', 'max:25'],
            'items.*.opoh_drug_code' => ['nullable', 'string', Rule::in($validCodes)],
        ]);

        $defaultHosp = trim((string) ($data['hospcode'] ?? ''));
        $now = now();
        $updated = 0;

        DB::transaction(function () use ($data, $defaultHosp, $now, &$updated) {
            foreach ($data['items'] as $item) {
                $hc = trim((string) ($item['hospcode'] ?? $defaultHosp));
                if ($hc === '') {
                    continue;
                }
                $opohCode = isset($item['opoh_drug_code']) && trim((string) $item['opoh_drug_code']) !== ''
                    ? trim((string) $item['opoh_drug_code'])
                    : null;

                $updated += DB::table('master_drugitems')
                    ->where('hospcode', $hc)
                    ->where('icode', $item['icode'])
                    ->update([
                        'opoh_drug_code' => $opohCode,
                        'updated_at'     => $now,
                    ]);
            }
        });

        return response()->json([
            'status'  => 'success',
            'updated' => $updated,
        ]);
    }
}
