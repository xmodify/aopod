<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Birth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BirthDataController extends Controller
{
    /**
     * Display birth data list.
     */
    public function index(Request $request)
    {
        if (!auth()->check() || !auth()->user()->canAccessBirthDashboard()) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }

        // Calculate calendar years in B.E. (byear)
        $fiscalYears = Birth::selectRaw('DISTINCT byear as fiscal_year')
            ->whereNotNull('byear')
            ->orderBy('fiscal_year', 'desc')
            ->pluck('fiscal_year')
            ->toArray();

        // Default selected year is latest available or current B.E. year
        $currentYearBE = date('Y') + 543;
        $defaultFiscalYear = $currentYearBE;

        $selectedYear = $request->input('fiscal_year', reset($fiscalYears) ?: $defaultFiscalYear);

        $births = [];
        if (auth()->user()->canAccessBirth()) {
            $births = Birth::where('byear', $selectedYear)->orderBy('id', 'desc')->get();
        }

        // Fetch births in the selected calendar year
        $birthsInYear = Birth::where('byear', $selectedYear)->get();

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

        foreach ($birthsInYear as $birth) {
            $m = (int)$birth->bmon;
            if (!in_array($m, $monthsOrder)) continue;

            $prov = str_pad(trim((string)$birth->prov), 2, '0', STR_PAD_LEFT);
            $amp = str_pad(trim((string)$birth->amp), 2, '0', STR_PAD_LEFT);
            $districtCode = $prov . $amp;

            if (in_array($districtCode, $districts)) {
                $chartData[$m][$districtCode]++;
            }
        }

        return view('admin.birth.index', compact('births', 'fiscalYears', 'selectedYear', 'chartData', 'districtNames'));
    }

    /**
     * Import Excel birth data.
     */
    public function import(Request $request)
    {
        if (!auth()->check() || !auth()->user()->canAccessBirth()) {
            return response()->json(['success' => false, 'message' => 'ไม่มีสิทธิ์ดำเนินการ'], 403);
        }

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:20480'],
        ]);

        try {
            $file = $request->file('file');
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
            $mappedData = [];
            $yearMonths = [];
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

                $byear = isset($data['byear']) && is_numeric($data['byear']) ? (int) $data['byear'] : null;
                $bmon = isset($data['bmon']) && is_numeric($data['bmon']) ? (int) $data['bmon'] : null;
                if ($byear === null || $bmon === null || $bmon < 1 || $bmon > 12) {
                    continue;
                }

                $yearMonths[sprintf('%04d-%02d', $byear, $bmon)] = [$byear, $bmon];

                $mappedData[] = [
                    'prov' => isset($data['prov']) ? trim((string) $data['prov']) : null,
                    'amp' => isset($data['amp']) ? trim((string) $data['amp']) : null,
                    'tb' => isset($data['tb']) ? trim((string) $data['tb']) : null,
                    'sex' => isset($data['sex']) ? trim((string) $data['sex']) : null,
                    'byear' => $byear,
                    'bmon' => $bmon,
                    'bdate' => isset($data['bdate']) && is_numeric($data['bdate']) ? (int) $data['bdate'] : null,
                    'nat' => isset($data['nat']) ? trim((string) $data['nat']) : null,
                    'no' => isset($data['no']) && is_numeric($data['no']) ? (int) $data['no'] : null,
                    'weight' => isset($data['weight']) && is_numeric($data['weight']) ? (int) $data['weight'] : null,
                    'mage' => isset($data['mage']) && is_numeric($data['mage']) ? (int) $data['mage'] : null,
                    'ket' => isset($data['ket']) ? trim((string) $data['ket']) : null,
                    'yptell' => isset($data['yptell']) && is_numeric($data['yptell']) ? (int) $data['yptell'] : null,
                    'mptell' => isset($data['mptell']) && is_numeric($data['mptell']) ? (int) $data['mptell'] : null,
                    'dptell' => isset($data['dptell']) && is_numeric($data['dptell']) ? (int) $data['dptell'] : null,
                    'maddr' => isset($data['maddr']) ? trim((string) $data['maddr']) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (empty($mappedData)) {
                return response()->json(['success' => false, 'message' => 'ไม่พบแถวข้อมูลที่มีปีและเดือนเกิดที่ถูกต้อง'], 400);
            }

            DB::transaction(function () use ($mappedData, $yearMonths) {
                // แทนที่เฉพาะคู่ (byear, bmon) ที่มีอยู่ในไฟล์ที่อัปโหลด เพื่อไม่ลบข้อมูลเดือนอื่นหรือปีอื่น
                foreach ($yearMonths as [$byear, $bmon]) {
                    Birth::where('byear', $byear)->where('bmon', $bmon)->delete();
                }

                foreach (array_chunk($mappedData, 500) as $chunk) {
                    Birth::insert($chunk);
                }
            });

            $thaiMonths = [1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
            ksort($yearMonths);
            $monthLabels = array_map(
                fn($ym) => ($thaiMonths[$ym[1]] ?? $ym[1]) . ' ' . $ym[0],
                array_values($yearMonths)
            );
            $scopeText = count($monthLabels) <= 3
                ? implode(', ', $monthLabels)
                : $monthLabels[0] . ' – ' . end($monthLabels) . ' (' . count($monthLabels) . ' เดือน)';

            return response()->json([
                'success' => true,
                'message' => 'นำเข้าข้อมูลการเกิดเรียบร้อยแล้วทั้งหมด ' . count($mappedData) . ' รายการ (แทนที่เฉพาะ ' . $scopeText . ')',
            ]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Birth data import error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการนำเข้าข้อมูล กรุณาตรวจสอบรูปแบบไฟล์และลองใหม่อีกครั้ง'
            ], 500);
        }
    }
}
