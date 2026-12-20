<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * จับคู่ห้องตรวจของแต่ละ รพ. กับคลินิกกลาง ใช้ในรายงานระยะเวลารอคอย OPD (สิทธิ์ admin กำหนดที่ route)
 * ห้องที่ยังไม่จับคู่ (clinic_code ว่าง) จะไม่ถูกนับในรายงานแยกคลินิก
 */
class ClinicController extends Controller
{
    /** main_setting: 'Y' = หน้าระยะเวลารอคอยแสดงรายงาน OPD แยกคลินิก */
    public const REPORT_SETTING = 'opd_waiting_by_clinic';

    private function departmentTable(): string
    {
        return Schema::hasTable('master_department') ? 'master_department' : 'clinic_department';
    }

    private function ensureTables(): void
    {
        $hasDept = Schema::hasTable('master_department') || Schema::hasTable('clinic_department');
        abort_unless(
            Schema::hasTable('clinic_group') && $hasDept && Schema::hasTable('opd_waiting_dep'),
            503,
            'ยังไม่มีตารางคลินิก กรุณากด Upgrade Structure'
        );
    }

    private function groups()
    {
        return DB::table('clinic_group')->orderBy('sort_order')->orderBy('clinic_code')->get(['clinic_code', 'clinic_name']);
    }

    public static function reportEnabled(): bool
    {
        return Schema::hasTable('main_setting')
            && DB::table('main_setting')->where('name', self::REPORT_SETTING)->value('value') === 'Y';
    }

    /** คลินิกทั้งหมด และห้องตรวจของ รพ. ที่เลือก (ไม่ส่ง hospcode = เฉพาะค่ากลาง) เรียงตามจำนวน visit 90 วันล่าสุด */
    public function departments(Request $request)
    {
        $this->ensureTables();
        $hospcode = $request->validate(['hospcode' => ['nullable', 'string', 'max:10']])['hospcode'] ?? '';

        $visits = DB::table('opd_waiting_dep')
            ->where('hospcode', $hospcode)
            ->where('vstdate', '>=', now()->subDays(90)->toDateString())
            ->select('depcode')
            ->selectRaw('SUM(visit_total) AS visits')
            ->groupBy('depcode')
            ->pluck('visits', 'depcode');

        $deptTable = $this->departmentTable();
        $deptQuery = DB::table($deptTable)->where('hospcode', $hospcode);
        if (Schema::hasColumn($deptTable, 'is_active')) {
            // แสดงห้องที่ active หรือห้องที่เคยจับคู่คลินิกไว้แล้ว
            $deptQuery->where(function ($q) {
                $q->where('is_active', 'Y')->orWhereNotNull('clinic_code');
            });
        }

        $departments = $deptQuery
            ->get(['depcode', 'depname', 'clinic_code'])
            ->map(fn($d) => [
                'depcode' => $d->depcode,
                'depname' => $d->depname,
                'clinic_code' => $d->clinic_code,
                'visits' => (int) ($visits[$d->depcode] ?? 0),
            ])
            ->sortBy([['visits', 'desc'], ['depcode', 'asc']])
            ->values();

        return response()->json([
            'clinics' => $this->groups(),
            'departments' => $departments,
            'report_enabled' => self::reportEnabled(),
        ]);
    }

    public function saveDepartments(Request $request)
    {
        $this->ensureTables();
        $data = $request->validate([
            'hospcode' => ['required', 'string', 'max:10'],
            'departments' => ['required', 'array', 'min:1', 'max:1000'],
            'departments.*.depcode' => ['required', 'string', 'max:20'],
            'departments.*.clinic_code' => ['nullable', 'string', Rule::in($this->groups()->pluck('clinic_code')->all())],
        ]);

        $deptTable = $this->departmentTable();
        DB::transaction(function () use ($data, $deptTable) {
            foreach ($data['departments'] as $row) {
                DB::table($deptTable)
                    ->where('hospcode', $data['hospcode'])
                    ->where('depcode', $row['depcode'])
                    ->update(['clinic_code' => $row['clinic_code'] ?? null, 'updated_at' => now()]);
            }
        });

        return response()->json(['message' => 'บันทึกการจับคู่ห้องตรวจแล้ว']);
    }

    public function storeGroup(Request $request)
    {
        $this->ensureTables();
        $name = $this->groupName($request);

        $number = 1;
        while (DB::table('clinic_group')->where('clinic_code', "C$number")->exists()) {
            $number++;
        }
        DB::table('clinic_group')->insert([
            'clinic_code' => "C$number",
            'clinic_name' => $name,
            'sort_order' => (int) DB::table('clinic_group')->max('sort_order') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'เพิ่มคลินิกแล้ว']);
    }

    public function updateGroup(Request $request, string $code)
    {
        $this->ensureTables();
        $name = $this->groupName($request);
        DB::table('clinic_group')->where('clinic_code', $code)->update(['clinic_name' => $name, 'updated_at' => now()]);

        return response()->json(['message' => 'แก้ชื่อคลินิกแล้ว']);
    }

    /** ลบคลินิก ห้องที่เคยอยู่ในคลินิกนี้กลับเป็นยังไม่จับคู่ */
    public function destroyGroup(string $code)
    {
        $this->ensureTables();
        $deptTable = $this->departmentTable();
        DB::transaction(function () use ($code, $deptTable) {
            DB::table($deptTable)->where('clinic_code', $code)->update(['clinic_code' => null, 'updated_at' => now()]);
            DB::table('clinic_group')->where('clinic_code', $code)->delete();
        });

        return response()->json(['message' => 'ลบคลินิกแล้ว']);
    }

    public function setReport(Request $request)
    {
        $this->ensureTables();
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $values = ['value' => $enabled ? 'Y' : 'N', 'updated_at' => now()];

        if (DB::table('main_setting')->where('name', self::REPORT_SETTING)->exists()) {
            DB::table('main_setting')->where('name', self::REPORT_SETTING)->update($values);
        } else {
            DB::table('main_setting')->insert($values + ['name' => self::REPORT_SETTING, 'created_at' => now()]);
        }

        return response()->json(['message' => $enabled ? 'เปิดรายงานแยกคลินิกแล้ว' : 'ปิดรายงานแยกคลินิกแล้ว']);
    }

    private function groupName(Request $request): string
    {
        return $request->validate(['clinic_name' => ['required', 'string', 'max:100']])['clinic_name'];
    }
}
