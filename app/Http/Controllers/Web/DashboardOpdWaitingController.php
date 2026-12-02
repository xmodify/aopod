<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardOpdWaitingController extends Controller
{
    private const STEPS = ['register', 'wait_screen', 'screen', 'wait_doctor', 'doctor', 'rx', 'lab', 'xray', 'total'];

    /**
     * GET /web/opd/waiting-data?budget_year=2570&month=11
     * ส่งผลรวมนาทีและจำนวนราย ให้หน้าเว็บคำนวณค่าเฉลี่ยเอง (รวมหลาย รพ./หลายวันได้ถูกต้อง)
     * ไม่ระบุ month = รายเดือนทั้งปีงบ, ระบุ month = รายวันของเดือนนั้น
     */
    public function data(Request $request)
    {
        $request->validate([
            'budget_year' => ['required', 'integer'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            // ประเภทวัน: ทุกวัน / วันทำการ / วันหยุด (เสาร์-อาทิตย์ และตาราง holiday)
            'day_type' => ['nullable', 'in:all,work,off'],
        ]);
        $dayType = $request->input('day_type') ?: 'all';

        if (!Schema::hasTable('opd_waiting_time') || !Schema::hasTable('opd_waiting_hour')) {
            return response()->json(['message' => 'ยังไม่มีตารางระยะเวลารอคอย กรุณากด Upgrade Structure'], 503);
        }

        $year = DB::table('budget_year')->where('LEAVE_YEAR_ID', $request->integer('budget_year'))->first();
        if (!$year) {
            return response()->json(['message' => 'ไม่พบปีงบประมาณ'], 404);
        }

        $start = substr($year->DATE_BEGIN, 0, 10);
        $end = substr($year->DATE_END, 0, 10);
        $unit = 'month';

        if ($request->filled('month')) {
            $month = $request->integer('month');
            // เดือนที่ไม่น้อยกว่าเดือนเริ่มปีงบ อยู่ในปีปฏิทินแรก ที่เหลืออยู่ปีถัดไป
            $calendarYear = (int) substr($start, 0, 4) + ($month >= (int) substr($start, 5, 2) ? 0 : 1);
            $start = sprintf('%04d-%02d-01', $calendarYear, $month);
            $end = date('Y-m-t', strtotime($start));
            $unit = 'day';
        }

        // ช่วงก่อนหน้าสำหรับเทียบ: เดือนก่อน หรือช่วงเดียวกันของปีงบก่อน
        $back = $unit === 'month' ? '-1 year' : '-1 month';
        $previousStart = date('Y-m-d', strtotime("$start $back"));
        $previousEnd = $unit === 'month' ? date('Y-m-d', strtotime("$end $back")) : date('Y-m-t', strtotime($previousStart));

        $period = $unit === 'month' ? 'SUBSTR(vstdate, 1, 7)' : 'SUBSTR(vstdate, 1, 10)';
        $today = now()->toDateString();

        $hasVersion = Schema::hasColumn('hospital_config', 'hosxp_version');
        $hospitals = DB::table('hospital_config')
            ->orderBy('hospcode')
            ->get(array_merge(['hospcode', 'hospname'], $hasVersion ? ['hosxp_version'] : []))
            ->map(fn($h) => [
                'hospcode' => $h->hospcode,
                'name' => $h->hospname,
                'version' => $h->hosxp_version ?? null,
            ]);

        // ER แยกตามความรุนแรง: ตารางใหม่ ถ้ายังไม่ได้ Upgrade Structure ให้ส่งรายการว่าง
        $hasEr = Schema::hasTable('er_waiting_time');
        $er = fn(string $a, string $b, ?string $periodExpr = null, string $type = 'all') => $hasEr
            ? $this->erLevels($a, $b, $periodExpr, $type)
            : collect();

        return response()->json([
            'hospitals' => $hospitals,
            // เวลาที่ รพ. แต่ละแห่งส่งข้อมูลล่าสุด
            'updated' => DB::table('opd_waiting_time')
                ->select('hospcode')
                ->selectRaw('MAX(updated_at) AS updated_at')
                ->groupBy('hospcode')
                ->pluck('updated_at', 'hospcode'),
            'today' => [
                'date' => $today,
                'updated_at' => DB::table('opd_waiting_time')->whereDate('vstdate', $today)->max('updated_at'),
                'rows' => $this->daily(DB::table('opd_waiting_time')->whereBetween('vstdate', [$today, $today]))
                    ->groupBy('hospcode', 'dept_type')
                    ->get(),
                'hours' => $this->hourly($today, $today),
                'er_levels' => $er($today, $today),
            ],
            'previous' => [
                'start' => $previousStart,
                'end' => $previousEnd,
                'rows' => $this->daily($this->ofDayType(DB::table('opd_waiting_time')->whereBetween('vstdate', [$previousStart, $previousEnd]), $previousStart, $previousEnd, $dayType))
                    ->groupBy('hospcode', 'dept_type')
                    ->get(),
                'er_levels' => $er($previousStart, $previousEnd, null, $dayType),
            ],
            'history' => [
                'start' => $start,
                'end' => $end,
                'unit' => $unit,
                'rows' => $this->daily($this->ofDayType(DB::table('opd_waiting_time')->whereBetween('vstdate', [$start, $end]), $start, $end, $dayType))
                    ->selectRaw("$period AS period")
                    ->groupBy('hospcode', 'dept_type', DB::raw($period))
                    ->orderBy('period')
                    ->get(),
                // แยกตามวัน/เดือนเดียวกับ rows เพื่อแสดงตารางรายชั่วโมง
                'hours' => $this->hourly($start, $end, $period, $dayType),
                'er_levels' => $er($start, $end, $period, $dayType),
                'day_type' => $dayType,
                // จำนวนวันหยุดราชการที่บันทึกไว้ในช่วง (0 = ยังไม่ได้กรอกปฏิทิน)
                'holidays' => count($this->holidays($start, $end)),
            ],
        ]);
    }

    private function holidays(string $start, string $end): array
    {
        if (!Schema::hasTable('holiday')) {
            return [];
        }

        return DB::table('holiday')->whereBetween('holiday_date', [$start, $end])->pluck('holiday_date')
            ->map(fn($d) => substr($d, 0, 10))->all();
    }

    /** กรองตามประเภทวัน โดยแยกที่ตอนทำรายงาน ข้อมูลที่ รพ. ส่งมายังเก็บครบทุกวัน */
    private function ofDayType(Builder $query, string $start, string $end, string $dayType): Builder
    {
        if ($dayType === 'all') {
            return $query;
        }

        $off = array_fill_keys($this->holidays($start, $end), true);
        for ($t = strtotime($start); $t <= strtotime($end); $t = strtotime('+1 day', $t)) {
            if (date('N', $t) >= 6) {
                $off[date('Y-m-d', $t)] = true;
            }
        }
        $dates = array_keys($off);

        return $dayType === 'off' ? $query->whereIn('vstdate', $dates) : $query->whereNotIn('vstdate', $dates);
    }

    private function hourly(string $start, string $end, ?string $period = null, string $dayType = 'all'): Collection
    {
        return $this->daily($this->ofDayType(DB::table('opd_waiting_hour')->whereBetween('vstdate', [$start, $end]), $start, $end, $dayType))
            ->addSelect('visit_hour')
            ->groupBy('hospcode', 'dept_type', 'visit_hour')
            ->when($period, fn(Builder $q) => $q->selectRaw("$period AS period")->groupBy(DB::raw($period)))
            ->orderBy('visit_hour')
            ->get();
    }

    /** ER แยกตามความรุนแรง รวมผลรวมนาทีและจำนวนราย (เฉลี่ยคำนวณที่หน้าเว็บ) ส่วน stay_max เป็นค่าสูงสุดของช่วง */
    private function erLevels(string $start, string $end, ?string $period = null, string $dayType = 'all'): Collection
    {
        $sums = ['SUM(visit_total) AS visit_total', 'MAX(stay_max) AS stay_max'];
        foreach (['register', 'triage', 'wait_doctor', 'doctor', 'stay'] as $step) {
            $sums[] = "SUM({$step}_sum) AS {$step}_sum";
            $sums[] = "SUM({$step}_cnt) AS {$step}_cnt";
        }

        return $this->ofDayType(DB::table('er_waiting_time')->whereBetween('vstdate', [$start, $end]), $start, $end, $dayType)
            ->select('hospcode', 'er_level')
            ->selectRaw(implode(', ', $sums))
            ->when($period, fn(Builder $q) => $q->selectRaw("$period AS period")->groupBy(DB::raw($period)))
            ->groupBy('hospcode', 'er_level')
            ->orderBy('er_level')
            ->get();
    }

    private function daily(Builder $query): Builder
    {
        $sums = ['SUM(visit_total) AS visit_total'];
        foreach (self::STEPS as $step) {
            $sums[] = "SUM({$step}_sum) AS {$step}_sum";
            $sums[] = "SUM({$step}_cnt) AS {$step}_cnt";
        }

        return $query->select('hospcode', 'dept_type')->selectRaw(implode(', ', $sums));
    }
}
