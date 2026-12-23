<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Death;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class DeathDataController extends Controller
{
    /**
     * Display death data list.
     */
    public function index(Request $request)
    {
        if (!auth()->check() || !auth()->user()->canAccessDeathDashboard()) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }

        // Calculate calendar years in B.E. (dyear)
        $fiscalYears = Death::selectRaw('DISTINCT dyear as fiscal_year')
            ->whereNotNull('dyear')
            ->orderBy('fiscal_year', 'desc')
            ->pluck('fiscal_year')
            ->toArray();

        // Default selected year is latest available or current B.E. year
        $currentYearBE = date('Y') + 543;
        $defaultFiscalYear = $currentYearBE;

        $selectedYear = $request->input('fiscal_year', reset($fiscalYears) ?: $defaultFiscalYear);
        $selectedDistrict = $request->input('district', 'all');

        $deaths = [];
        if (auth()->user()->canAccessDeath()) {
            $deathsQuery = Death::where('dyear', $selectedYear);
            if ($selectedDistrict !== 'all') {
                $deathsQuery->where('lccaattmm', 'like', $selectedDistrict . '%');
            }
            $deaths = $deathsQuery->orderBy('id', 'desc')->get();
        }
        $hospitals = \App\Models\Hospital::where('is_active', true)->where('hospcode', '!=', '00025')->get();

        // Fetch deaths in the selected calendar year
        $deathsInYear = Death::where('dyear', $selectedYear)->get();

        // Initialize monthly data for Amnat Charoen districts (3701 - 3707) starting from January to December
        $monthsOrder = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
        $districts = ['3701', '3702', '3703', '3704', '3705', '3706', '3707'];
        $districtNames = [
            '3701' => 'อ.เมืองอำนาจเจริญ',
            '3702' => 'อ.ชานุมาน',
            '3703' => 'อ.ปทุมราชวงศา',
            '3704' => 'อ.พนา',
            '3705' => 'อ.เสนางคนิคม',
            '3706' => 'อ.หัวตะพาน',
            '3707' => 'อ.ลืออำนาจ',
        ];

        $chartData = [];
        foreach ($monthsOrder as $m) {
            $chartData[$m] = array_fill_keys($districts, 0);
        }

        foreach ($deathsInYear as $death) {
            $m = (int)$death->dmon;
            if (!in_array($m, $monthsOrder)) continue;

            $districtCode = substr($death->lccaattmm, 0, 4);
            if (in_array($districtCode, $districts)) {
                $chartData[$m][$districtCode]++;
            }
        }

        // --- Calculate Top 20 Causes of Death (Primary Diagnosis) ---
        $topCausesQuery = Death::where('dyear', $selectedYear);
        if ($selectedDistrict !== 'all') {
            $topCausesQuery->where('lccaattmm', 'like', $selectedDistrict . '%');
        }
        $topCausesRaw = $topCausesQuery->select(
            'ncause',
            DB::raw('SUM(CASE WHEN sex = "1" THEN 1 ELSE 0 END) as male_count'),
            DB::raw('SUM(CASE WHEN sex = "2" THEN 1 ELSE 0 END) as female_count'),
            DB::raw('COUNT(*) as total_count')
        )
        ->groupBy('ncause')
        ->orderByDesc('total_count')
        ->take(20)
        ->get();

        $topCauses = $topCausesRaw->map(function ($cause) {
            return [
                'code' => $cause->ncause ?: '-',
                'description' => \App\Services\Icd10Service::getDescription($cause->ncause),
                'male' => (int)$cause->male_count,
                'female' => (int)$cause->female_count,
                'total' => (int)$cause->total_count,
            ];
        });

        // --- Calculate 21 Cause Groups (รง.504) ---
        $allCausesQuery = Death::where('dyear', $selectedYear);
        if ($selectedDistrict !== 'all') {
            $allCausesQuery->where('lccaattmm', 'like', $selectedDistrict . '%');
        }
        $allDeathsForGrouping = $allCausesQuery->select('ncause', 'sex')->get();

        $causeGroups = [];
        foreach (\App\Services\Icd10Service::getAllGroups() as $groupNum => $groupName) {
            $causeGroups[$groupNum] = [
                'group_num' => $groupNum,
                'name' => $groupName,
                'male' => 0,
                'female' => 0,
                'total' => 0,
            ];
        }

        foreach ($allDeathsForGrouping as $deathRecord) {
            $groupNum = \App\Services\Icd10Service::getGroupNumber($deathRecord->ncause);
            if (isset($causeGroups[$groupNum])) {
                if ($deathRecord->sex == '1') {
                    $causeGroups[$groupNum]['male']++;
                } elseif ($deathRecord->sex == '2') {
                    $causeGroups[$groupNum]['female']++;
                }
                $causeGroups[$groupNum]['total']++;
            }
        }

        // Sort groups by total count descending
        usort($causeGroups, function ($a, $b) {
            return $b['total'] <=> $a['total'];
        });

        return view('admin.death.index', compact(
            'deaths', 'hospitals', 'fiscalYears', 'selectedYear', 
            'chartData', 'districtNames', 'selectedDistrict', 
            'topCauses', 'causeGroups'
        ));
    }

    /**
     * Import Excel death data.
     */
    public function import(Request $request)
    {
        if (!auth()->check() || !auth()->user()->canAccessDeath()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:20480'],
        ]);

        try {
            $file = $request->file('file');
            if (!$file) {
                return response()->json(['success' => false, 'message' => 'ไม่พบไฟล์ที่อัปโหลด กรุณาตรวจสอบขนาดไฟล์ไม่เกินขีดจำกัดของเซิร์ฟเวอร์'], 400);
            }
            $extension = strtolower($file->getClientOriginalExtension());
            if (!in_array($extension, ['xlsx', 'xls', 'csv'])) {
                return response()->json(['success' => false, 'message' => 'กรุณาอัปโหลดไฟล์ Excel (.xlsx, .xls) หรือ CSV เท่านั้น'], 400);
            }
            $spreadsheet = IOFactory::load($file->getRealPath());
            
            // Try to find Sheet2 as requested, fallback to active sheet
            $sheet = $spreadsheet->getSheetByName('Sheet2') ?? $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json(['success' => false, 'message' => 'ไม่พบข้อมูลที่สามารถนำเข้าได้ในไฟล์ Excel'], 400);
            }

            // Map headers to column indices
            $headers = array_map(fn($v) => strtoupper(trim((string) $v)), $rows[0]);

            $now = now();
            // ใช้ pid เป็นคีย์ป้องกันข้อมูลซ้ำภายในไฟล์เดียวกัน (รายการหลังทับรายการแรก)
            $byPid = [];
            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                if (empty($row) || trim((string) ($row[0] ?? '')) === '') {
                    continue;
                }

                $data = [];
                foreach ($headers as $index => $headerName) {
                    if ($headerName === '') {
                        continue;
                    }
                    $data[strtolower($headerName)] = $row[$index] ?? null;
                }

                $pid = isset($data['pid']) ? trim((string) $data['pid']) : '';
                if ($pid === '') {
                    continue;
                }

                $byPid[$pid] = [
                    'pid' => $pid,
                    'sex' => isset($data['sex']) ? trim((string) $data['sex']) : null,
                    'age' => isset($data['age']) && is_numeric($data['age']) ? (int) $data['age'] : null,
                    'ddate' => isset($data['ddate']) && is_numeric($data['ddate']) ? (int) $data['ddate'] : null,
                    'dmon' => isset($data['dmon']) && is_numeric($data['dmon']) ? (int) $data['dmon'] : null,
                    'dyear' => isset($data['dyear']) && is_numeric($data['dyear']) ? (int) $data['dyear'] : null,
                    'drcode' => isset($data['drcode']) ? trim((string) $data['drcode']) : null,
                    'hos_id' => isset($data['hos_id']) ? trim((string) $data['hos_id']) : null,
                    'lccaattmm' => isset($data['lccaattmm']) ? trim((string) $data['lccaattmm']) : null,
                    'ncause' => isset($data['ncause']) ? trim((string) $data['ncause']) : null,
                    'bdate' => isset($data['bdate']) && is_numeric($data['bdate']) ? (int) $data['bdate'] : null,
                    'bmon' => isset($data['bmon']) && is_numeric($data['bmon']) ? (int) $data['bmon'] : null,
                    'byear' => isset($data['byear']) && is_numeric($data['byear']) ? (int) $data['byear'] : null,
                    'dplace' => isset($data['dplace']) ? trim((string) $data['dplace']) : null,
                    'ghos' => isset($data['ghos']) ? trim((string) $data['ghos']) : null,
                    'codepro' => isset($data['codepro']) ? trim((string) $data['codepro']) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (empty($byPid)) {
                return response()->json(['success' => false, 'message' => 'ไม่พบแถวข้อมูลที่มีค่า PID ที่ถูกต้อง'], 400);
            }

            $insertedCount = 0;
            $updatedCount = 0;

            DB::transaction(function () use (&$byPid, &$insertedCount, &$updatedCount) {
                $pids = array_keys($byPid);
                // อ่าน created_at เดิมของ PID ที่มีอยู่แล้ว เพื่อคงเวลาสร้างเดิมและนับจำนวนอัปเดต/เพิ่มใหม่ได้แม่นยำ
                $existing = [];
                foreach (array_chunk($pids, 500) as $pidChunk) {
                    foreach (Death::whereIn('pid', $pidChunk)->get(['pid', 'created_at']) as $row) {
                        if (!isset($existing[$row->pid])) {
                            $existing[$row->pid] = $row->created_at;
                        }
                    }
                }

                foreach ($byPid as $pid => &$record) {
                    if (array_key_exists($pid, $existing)) {
                        $updatedCount++;
                        if ($existing[$pid] !== null) {
                            $record['created_at'] = $existing[$pid];
                        }
                    } else {
                        $insertedCount++;
                    }
                }
                unset($record);

                // Upsert แบบ chunk: ลบเฉพาะ PID ที่ตรงกัน (ล้างข้อมูลซ้ำเดิมด้วย) แล้วแทรกข้อมูลล่าสุด ไม่กระทบเดือนอื่น
                foreach (array_chunk($pids, 500) as $pidChunk) {
                    Death::whereIn('pid', $pidChunk)->delete();
                }

                foreach (array_chunk(array_values($byPid), 500) as $chunk) {
                    Death::insert($chunk);
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'นำเข้าข้อมูลการตายเรียบร้อยแล้วทั้งหมด ' . count($byPid) . " รายการ (เพิ่มใหม่ {$insertedCount}, อัปเดต {$updatedCount})",
            ]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Death data import error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการนำเข้าข้อมูล กรุณาตรวจสอบรูปแบบไฟล์และลองใหม่อีกครั้ง'
            ], 500);
        }
    }
}
