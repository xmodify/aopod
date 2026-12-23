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
     * GET /web/opd/waiting
     * หน้าระยะเวลารอคอย OPD | ER แยกจากหน้าข้อมูลบริการ OPD
     */
    public function index(Request $request)
    {
        $budget_year_select = DB::table('budget_year')
            ->select('LEAVE_YEAR_ID', 'LEAVE_YEAR_NAME')
            ->orderByDesc('LEAVE_YEAR_ID')
            ->limit(5)
            ->get();
        $budget_year_now = DB::table('budget_year')
            ->whereDate('DATE_END', '>=', date('Y-m-d'))
            ->whereDate('DATE_BEGIN', '<=', date('Y-m-d'))
            ->value('LEAVE_YEAR_ID');
        $budget_year = $request->integer('budget_year')
            ?: ($budget_year_now ?: optional($budget_year_select->first())->LEAVE_YEAR_ID);
        $dept = strtolower((string) $request->query('dept', 'opd')) === 'er' ? 'ER' : 'OPD';

        return view('dashboard_opd_waiting', compact('budget_year_select', 'budget_year', 'dept'));
    }

    /**
     * GET /web/opd/waiting-data?budget_year=2570&month=11
     * ส่งผลรวมนาทีและจำนวนราย ให้หน้าเว็บคำนวณค่าเฉลี่ยเอง (รวมหลาย รพ./หลายวันได้ถูกต้อง)
     * ไม่ระบุ month = รายเดือนทั้งปีงบ, ระบุ month = รายวันของเดือนนั้น
     * เมื่อเปิดรายงานแยกคลินิก (by_clinic) แถว OPD มาจากตารางรายห้องตรวจ เฉพาะห้องที่จับคู่คลินิกแล้ว
     * และมี clinic_code ให้หน้าเว็บกรอง ส่วนแถว ER มาจากตารางเดิม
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

        $deptTable = Schema::hasTable('master_department') ? 'master_department' : 'clinic_department';
        $byClinic = ClinicController::reportEnabled()
            && Schema::hasTable('clinic_group') && Schema::hasTable($deptTable)
            && Schema::hasTable('opd_waiting_dep') && Schema::hasTable('opd_waiting_dep_hour');

        return response()->json([
            'by_clinic' => $byClinic,
            'clinics' => $byClinic
                ? DB::table('clinic_group')->orderBy('sort_order')->orderBy('clinic_code')->get(['clinic_code', 'clinic_name'])
                : [],
            // คลินิกที่แต่ละ รพ. จับคู่ห้องไว้ ใช้บอกว่าว่างเพราะอะไร
            'mapped' => $byClinic
                ? DB::table($deptTable)->whereNotNull('clinic_code')->distinct()->get(['hospcode', 'clinic_code'])
                    ->groupBy('hospcode')->map(fn($rows) => $rows->pluck('clinic_code'))
                : [],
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
                'rows' => $this->rows($byClinic, $today, $today),
                'hours' => $this->hourly($byClinic, $today, $today),
                'rooms' => $byClinic ? $this->rooms($today, $today) : [],
                'er_levels' => $er($today, $today),
            ],
            'previous' => [
                'start' => $previousStart,
                'end' => $previousEnd,
                'rows' => $this->rows($byClinic, $previousStart, $previousEnd, null, $dayType),
                'er_levels' => $er($previousStart, $previousEnd, null, $dayType),
            ],
            'history' => [
                'start' => $start,
                'end' => $end,
                'unit' => $unit,
                'rows' => $this->rows($byClinic, $start, $end, $period, $dayType),
                // แยกตามวัน/เดือนเดียวกับ rows เพื่อแสดงตารางรายชั่วโมง
                'hours' => $this->hourly($byClinic, $start, $end, $period, $dayType),
                'rooms' => $byClinic ? $this->rooms($start, $end, $dayType) : [],
                'er_levels' => $er($start, $end, $period, $dayType),
                'day_type' => $dayType,
                // จำนวนวันหยุดราชการที่บันทึกไว้ในช่วง (0 = ยังไม่ได้กรอกปฏิทิน)
                'holidays' => count($this->holidays($start, $end)),
            ],
        ]);
    }

    /**
     * GET /web/opd/waiting-room-data?budget_year=2570&month=12&hospcode=10703&depcode=010
     * ดึงข้อมูลราย period และรายชั่วโมงเฉพาะห้องตรวจย่อย 1 ห้อง (ใช้ตอนคลิกชื่อห้องตรวจในตารางแยกห้องตรวจ)
     */
    public function roomData(Request $request)
    {
        $request->validate([
            'budget_year' => ['required', 'integer'],
            'month'       => ['nullable', 'integer', 'between:1,12'],
            'day_type'    => ['nullable', 'in:all,work,off'],
            'hospcode'    => ['required', 'string', 'max:20'],
            'depcode'     => ['required', 'string', 'max:30'],
        ]);

        if (!Schema::hasTable('opd_waiting_dep') || !Schema::hasTable('opd_waiting_dep_hour')) {
            return response()->json(['message' => 'ยังไม่มีตารางระยะเวลารอคอยรายห้องตรวจ'], 503);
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
            $calendarYear = (int) substr($start, 0, 4) + ($month >= (int) substr($start, 5, 2) ? 0 : 1);
            $start = sprintf('%04d-%02d-01', $calendarYear, $month);
            $end = date('Y-m-t', strtotime($start));
            $unit = 'day';
        }

        $period = $unit === 'month' ? 'SUBSTR(vstdate, 1, 7)' : 'SUBSTR(vstdate, 1, 10)';
        $dayType = $request->input('day_type') ?: 'all';
        $hospcode = trim((string) $request->input('hospcode'));
        $depcode = trim((string) $request->input('depcode'));

        $rows = $this->ofDayType(
            DB::table('opd_waiting_dep')
                ->where('hospcode', $hospcode)
                ->where('depcode', $depcode)
                ->whereBetween('vstdate', [$start, $end]),
            $start,
            $end,
            $dayType
        )
            ->selectRaw("{$period} AS period, 'OPD' AS dept_type, " . $this->sums('opd_waiting_dep'))
            ->groupBy(DB::raw($period))
            ->orderBy('period')
            ->get();

        $hours = $this->ofDayType(
            DB::table('opd_waiting_dep_hour')
                ->where('hospcode', $hospcode)
                ->where('depcode', $depcode)
                ->whereBetween('vstdate', [$start, $end]),
            $start,
            $end,
            $dayType
        )
            ->select('visit_hour')
            ->selectRaw("{$period} AS period, 'OPD' AS dept_type, " . $this->sums('opd_waiting_dep_hour'))
            ->groupBy('visit_hour', DB::raw($period))
            ->orderBy('period')
            ->orderBy('visit_hour')
            ->get();

        return response()->json([
            'hospcode' => $hospcode,
            'depcode'  => $depcode,
            'rows'     => $rows,
            'hours'    => $hours,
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

    /** สรุปราย รพ. (และราย period ถ้าระบุ) */
    private function rows(bool $byClinic, string $start, string $end, ?string $period = null, string $dayType = 'all'): Collection
    {
        return $this->summarize('opd_waiting_time', 'opd_waiting_dep', $byClinic, $start, $end, $period, $dayType);
    }

    private function hourly(bool $byClinic, string $start, string $end, ?string $period = null, string $dayType = 'all'): Collection
    {
        return $this->summarize('opd_waiting_hour', 'opd_waiting_dep_hour', $byClinic, $start, $end, $period, $dayType, ['visit_hour']);
    }

    /** ข้อมูลจากตาราง opd_waiting_* เฉพาะ OPD (ER ใช้ er_waiting_time เท่านั้น) */
    private function summarize(string $table, string $roomTable, bool $byClinic, string $start, string $end, ?string $period, string $dayType, array $extra = []): Collection
    {
        $finish = fn(Builder $q) => $q
            ->when($extra, fn(Builder $q) => $q->addSelect($extra)->groupBy($extra))
            ->when($period, fn(Builder $q) => $q->selectRaw("$period AS period")->groupBy(DB::raw($period))->orderBy('period'))
            ->when($extra, fn(Builder $q) => $q->orderBy('visit_hour'))
            ->get();

        if (!$byClinic) {
            return $finish(
                $this->ofDayType(DB::table($table)->whereBetween('vstdate', [$start, $end]), $start, $end, $dayType)
                    ->where('dept_type', 'OPD')
                    ->select('hospcode', 'dept_type')
                    ->selectRaw($this->sums($table))
                    ->groupBy('hospcode', 'dept_type')
            );
        }

        $mapped = $finish(
            $this->mappedRooms($roomTable, $start, $end, $dayType)
                ->select('w.hospcode', 'c.clinic_code')
                ->selectRaw("'OPD' AS dept_type, " . $this->sums($roomTable))
                ->groupBy('w.hospcode', 'c.clinic_code')
        );

        // รพ. ที่ยังไม่จับคู่คลินิก หรือวันก่อนหน้าที่ agent ยังไม่ส่งข้อมูลรายห้อง ใช้ OPD รวมจากตารางเดิมแทน
        // ให้ยังเห็นข้อมูลในมุมมอง "รวมทุกคลินิก" (clinic_code = null จึงไม่ถูกนับในคลินิกที่เลือก)
        $deptTable = Schema::hasTable('master_department') ? 'master_department' : 'clinic_department';
        $mappedHospcodes = DB::table($deptTable)
            ->whereNotNull('clinic_code')
            ->distinct()
            ->pluck('hospcode')
            ->all();
        $fallback = $finish(
            $this->ofDayType(DB::table($table)->whereBetween('vstdate', [$start, $end]), $start, $end, $dayType)
                ->where('dept_type', 'OPD')
                ->when($mappedHospcodes, function (Builder $q) use ($table, $roomTable, $mappedHospcodes) {
                    $q->where(function (Builder $sub) use ($table, $roomTable, $mappedHospcodes) {
                        $sub->whereNotIn("{$table}.hospcode", $mappedHospcodes)
                            ->orWhereNotExists(function (Builder $exists) use ($table, $roomTable) {
                                $exists->select(DB::raw(1))
                                    ->from($roomTable)
                                    ->whereColumn("{$roomTable}.hospcode", "{$table}.hospcode")
                                    ->whereColumn("{$roomTable}.vstdate", "{$table}.vstdate");
                            });
                    });
                })
                ->select('hospcode', 'dept_type')
                ->selectRaw('NULL AS clinic_code, ' . $this->sums($table))
                ->groupBy('hospcode', 'dept_type')
        );

        return $mapped->concat($fallback)->values();
    }

    /** รายห้องตรวจที่จับคู่แล้ว รวมทั้งช่วง */
    private function rooms(string $start, string $end, string $dayType = 'all'): Collection
    {
        return $this->mappedRooms('opd_waiting_dep', $start, $end, $dayType)
            ->select('w.hospcode', 'w.depcode', 'c.depname', 'c.clinic_code')
            ->selectRaw($this->sums('opd_waiting_dep'))
            ->groupBy('w.hospcode', 'w.depcode', 'c.depname', 'c.clinic_code')
            ->orderByDesc('visit_total')
            ->get();
    }

    private function mappedRooms(string $table, string $start, string $end, string $dayType): Builder
    {
        $deptTable = Schema::hasTable('master_department') ? 'master_department' : 'clinic_department';
        $query = DB::table("$table as w")
            ->join("{$deptTable} as c", fn($join) => $join->on('c.hospcode', '=', 'w.hospcode')->on('c.depcode', '=', 'w.depcode'))
            ->whereNotNull('c.clinic_code')
            ->whereBetween('vstdate', [$start, $end]);

        return $this->ofDayType($query, $start, $end, $dayType);
    }

    /** ER แยกตามความรุนแรง รวมผลรวมนาทีและจำนวนราย (เฉลี่ยคำนวณที่หน้าเว็บ) ส่วน stay_max เป็นค่าสูงสุดของช่วง */
    private function erLevels(string $start, string $end, ?string $period = null, string $dayType = 'all'): Collection
    {
        $sums = ['SUM(visit_total) AS visit_total', 'MAX(stay_max) AS stay_max'];
        foreach (['register', 'triage', 'wait_doctor', 'doctor', 'stay'] as $step) {
            $sums[] = "SUM({$step}_sum) AS {$step}_sum";
            $sums[] = "SUM({$step}_cnt) AS {$step}_cnt";
        }
        // เกณฑ์เวลา ER และ 20-70-30: ฐานของ % นับเฉพาะวันที่ agent ส่งค่านี้มา (ค่า null = agent รุ่นเก่า)
        if (Schema::hasColumn('er_waiting_time', 'p203_cnt')) {
            foreach (['triage' => 'triage', 'doctor' => 'wait_doctor', 'stay' => 'stay'] as $kpi => $step) {
                $sums[] = "SUM({$kpi}_ok_cnt) AS {$kpi}_ok_cnt";
                $sums[] = "SUM(CASE WHEN {$kpi}_ok_cnt IS NOT NULL THEN {$step}_cnt ELSE 0 END) AS {$kpi}_ok_base";
            }
            $sums[] = 'SUM(CASE WHEN p20_ok_cnt IS NOT NULL THEN wait_doctor_cnt ELSE 0 END) AS p20_cnt';
            $sums[] = 'SUM(CASE WHEN stay_ok_cnt IS NOT NULL THEN stay_sum ELSE 0 END) AS p120_sum';
            foreach (['p203_cnt', 'p20_sum', 'p70_sum', 'p30_sum', 'p20_ok_cnt', 'p70_ok_cnt', 'p30_ok_cnt', 'p120_ok_cnt'] as $col) {
                $sums[] = "SUM({$col}) AS {$col}";
            }
            if (Schema::hasColumn('er_waiting_time', 'p70_cnt')) {
                $sums[] = 'SUM(p70_cnt) AS p70_cnt';
                $sums[] = 'SUM(p30_cnt) AS p30_cnt';
            }
        }

        return $this->ofDayType(DB::table('er_waiting_time')->whereBetween('vstdate', [$start, $end]), $start, $end, $dayType)
            ->select('hospcode', 'er_level')
            ->selectRaw(implode(', ', $sums))
            ->when($period, fn(Builder $q) => $q->selectRaw("$period AS period")->groupBy(DB::raw($period)))
            ->groupBy('hospcode', 'er_level')
            ->orderBy('er_level')
            ->get();
    }

    /** ผลรวมนาทีและจำนวนราย (ค่าเฉลี่ยคำนวณที่หน้าเว็บ) */
    private function sums(string $table): string
    {
        $sums = ['SUM(visit_total) AS visit_total'];
        foreach (self::STEPS as $step) {
            $sums[] = "SUM({$step}_sum) AS {$step}_sum";
            $sums[] = "SUM({$step}_cnt) AS {$step}_cnt";
        }
        if (Schema::hasColumn($table, 'total_over2h')) {
            // ฐานของ % นับเฉพาะวันที่ agent ส่งค่านี้มา
            $sums[] = 'SUM(total_over2h) AS total_over2h';
            $sums[] = 'SUM(CASE WHEN total_over2h IS NOT NULL THEN total_cnt ELSE 0 END) AS total_over2h_base';
        }

        return implode(', ', $sums);
    }
}
