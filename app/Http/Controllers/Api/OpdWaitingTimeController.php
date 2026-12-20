<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OpdWaitingTimeController extends Controller
{
    private const STEPS = ['register', 'wait_screen', 'screen', 'wait_doctor', 'doctor', 'rx', 'lab', 'xray', 'total'];

    /** ช่วงเวลาของ ER แยกตามความรุนแรง (er_regist) */
    private const ER_STEPS = ['register', 'triage', 'wait_doctor', 'doctor', 'stay'];

    /** ตัวชี้วัด ER (จำนวนรายที่ทันเกณฑ์ และ 20-70-30 แยกช่วง) agent รุ่นเก่าไม่ส่ง จึงเก็บเป็น null */
    private const ER_KPI = [
        'triage_ok_cnt', 'doctor_ok_cnt', 'stay_ok_cnt',
        'p203_cnt', 'p70_cnt', 'p30_cnt',
        'p20_sum', 'p70_sum', 'p30_sum',
        'p20_ok_cnt', 'p70_ok_cnt', 'p30_ok_cnt', 'p120_ok_cnt',
    ];

    /** คอลัมน์สรุปที่ตารางรายวันและรายชั่วโมงมีเหมือนกัน */
    private function summary(array $row): array
    {
        $values = ['dept_type' => $row['dept_type'], 'visit_total' => $row['visit_total']];
        foreach (self::STEPS as $step) {
            $values["{$step}_sum"] = $row["{$step}_sum"] ?? 0;
            $values["{$step}_cnt"] = $row["{$step}_cnt"] ?? 0;
        }
        $values['total_over2h'] = $row['total_over2h'] ?? null; // agent รุ่นเก่าไม่ส่ง

        return $values;
    }

    /** ยังไม่ได้ Upgrade Structure: ตัดคอลัมน์ที่ตารางยังไม่มี เพื่อให้รับข้อมูลส่วนอื่นได้ตามเดิม */
    private function fit(string $table, array $rows): array
    {
        if (Schema::hasColumn($table, 'total_over2h')) {
            return $rows;
        }

        return array_map(fn(array $row) => array_diff_key($row, ['total_over2h' => true]), $rows);
    }

    private function erSummary(array $row): array
    {
        $values = ['er_level' => $row['er_level'], 'visit_total' => $row['visit_total'], 'stay_max' => $row['stay_max'] ?? 0];
        foreach (self::ER_STEPS as $step) {
            $values["{$step}_sum"] = $row["{$step}_sum"] ?? 0;
            $values["{$step}_cnt"] = $row["{$step}_cnt"] ?? 0;
        }
        foreach (self::ER_KPI as $kpi) {
            $values[$kpi] = $row[$kpi] ?? null;
        }

        return $values;
    }

    /** ยังไม่ได้ Upgrade Structure: ตัดคอลัมน์ KPI ที่ตาราง ER ยังไม่มี */
    private function fitEr(array $rows): array
    {
        $missing = array_filter(self::ER_KPI, fn($c) => !Schema::hasColumn('er_waiting_time', $c));
        if (!$missing) {
            return $rows;
        }

        return array_map(fn(array $row) => array_diff_key($row, array_flip($missing)), $rows);
    }

    /**
     * รหัสความรุนแรงนอก 1-5 (เช่นค่าที่ไม่มีในตารางอ้างอิงของ HIS) รวมเข้า 0 = ไม่ระบุ
     * แทนการปฏิเสธทั้ง batch (agent รุ่นเก่าส่งค่าดิบมา)
     */
    private function normalizeErLevels(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $level = $row['er_level'] ?? null;
            if (is_numeric($level) && ((int) $level < 0 || (int) $level > 5)) {
                $row['er_level'] = $level = 0;
            }
            if (!is_numeric($level) || !isset($out[(int) $level])) {
                $out[is_numeric($level) ? (int) $level : 'x' . count($out)] = $row;
                continue;
            }

            $key = (int) $level;
            foreach ($row as $field => $value) {
                if ($field === 'er_level' || !is_numeric($value)) {
                    continue;
                }
                $out[$key][$field] = $field === 'stay_max'
                    ? max($out[$key][$field] ?? 0, $value)
                    : ($out[$key][$field] ?? 0) + $value;
            }
        }

        return array_values($out);
    }

    /**
     * ตรวจแถวรายห้องตรวจเอง ไม่ใช้กฎแบบ .* ของ Validator เพราะมีได้หลายร้อยแถวต่อวันจน agent หมดเวลารอ
     */
    private function departmentRows(mixed $rows, string $field, bool $hourly): array
    {
        $fail = fn(string $message) => throw ValidationException::withMessages([$field => $message]);
        if (!is_array($rows)) {
            $fail('ต้องเป็นรายการ');
        }

        $out = [];
        foreach ($rows as $row) {
            $depcode = is_array($row) ? ($row['depcode'] ?? null) : null;
            if (!is_scalar($depcode) || (string) $depcode === '' || mb_strlen((string) $depcode) > 20) {
                $fail('รหัสห้องตรวจไม่ถูกต้อง');
            }
            $values = ['depcode' => (string) $depcode, 'visit_total' => $row['visit_total'] ?? null];
            foreach (self::STEPS as $step) {
                $values["{$step}_sum"] = $row["{$step}_sum"] ?? 0;
                $values["{$step}_cnt"] = $row["{$step}_cnt"] ?? 0;
            }
            foreach (array_slice($values, 1) as $value) {
                if (!is_numeric($value) || $value < 0) {
                    $fail('ค่าตัวเลขไม่ถูกต้อง');
                }
            }
            $over = $row['total_over2h'] ?? null;
            if ($over !== null && (!is_numeric($over) || $over < 0)) {
                $fail('ค่าตัวเลขไม่ถูกต้อง');
            }
            $values['total_over2h'] = $over;
            $key = $values['depcode'];
            if ($hourly) {
                $hour = $row['visit_hour'] ?? null;
                if (!is_numeric($hour) || $hour < 0) {
                    $fail('ชั่วโมงไม่ถูกต้อง');
                }
                if ($hour > 23) {
                    continue; // เหมือน hours: ตัดเฉพาะแถวรายชั่วโมง ยอดรายวันยังนับอยู่
                }
                $values = ['visit_hour' => (int) $hour] + $values;
                $key = (int) $hour . '|' . $key;
            }
            $out[$key] = $values + ['depname' => mb_substr((string) ($row['depname'] ?? ''), 0, 255)];
        }

        return array_values($out);
    }

    /**
     * POST /api/opd_waiting_time
     * 1 record = 1 วัน ({vstdate, daily: [...], hours: [...]})
     * ข้อมูลของ รพ. ในวันที่ส่งมาจะถูกแทนที่ทั้งชุด รายการว่างหมายถึงวันนั้นไม่มีข้อมูล
     */
    public function ingest(Request $request)
    {
        $hospital = Auth::user();
        if (!$hospital || !$hospital->tokenCan('ingest')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate(['records' => ['required', 'array', 'min:1']]);

        // ตรวจทีละวัน: กฎแบบ records.*.hours.* กับทั้งก้อนจะช้าขึ้นแบบยกกำลังสองจน agent หมดเวลารอ
        $rules = [
            'vstdate' => ['required', 'date_format:Y-m-d'],
            'daily' => ['present', 'array'],
            'daily.*.dept_type' => ['required', 'in:OPD,ER'],
            'daily.*.visit_total' => ['required', 'integer', 'min:0'],
            'hours' => ['present', 'array'],
            'hours.*.dept_type' => ['required', 'in:OPD,ER'],
            'hours.*.visit_hour' => ['required', 'integer', 'between:0,23'],
            'hours.*.visit_total' => ['required', 'integer', 'min:0'],
        ];
        foreach (['daily', 'hours'] as $set) {
            foreach (self::STEPS as $step) {
                $rules["{$set}.*.{$step}_sum"] = ['nullable', 'numeric', 'min:0'];
                $rules["{$set}.*.{$step}_cnt"] = ['nullable', 'integer', 'min:0'];
            }
        }
        $rules['daily.*.total_over2h'] = $rules['hours.*.total_over2h'] = ['nullable', 'integer', 'min:0'];
        // agent รุ่นเก่าไม่ส่ง er_levels จึงไม่บังคับ และจะไม่ล้างข้อมูลระดับความรุนแรงเดิม
        $rules['er_levels'] = ['nullable', 'array'];
        $rules['er_levels.*.er_level'] = ['required', 'integer', 'between:0,5'];
        $rules['er_levels.*.visit_total'] = ['required', 'integer', 'min:0'];
        $rules['er_levels.*.stay_max'] = ['nullable', 'numeric', 'min:0'];
        foreach (self::ER_STEPS as $step) {
            $rules["er_levels.*.{$step}_sum"] = ['nullable', 'numeric', 'min:0'];
            $rules["er_levels.*.{$step}_cnt"] = ['nullable', 'integer', 'min:0'];
        }
        foreach (self::ER_KPI as $kpi) {
            $rules["er_levels.*.{$kpi}"] = ['nullable', 'numeric', 'min:0'];
        }
        // HOSxP บางรายมีเวลามารับบริการเกิน 23:59 (คอลัมน์ TIME เก็บได้) ตัดเฉพาะแถวรายชั่วโมงนั้น
        // ไม่ปฏิเสธข้อมูลทั้งช่วง ยอดรายวันยังนับรายเหล่านี้อยู่
        $input = array_map(function ($record) {
            $record = (array) $record;
            if (is_array($record['hours'] ?? null)) {
                $record['hours'] = array_values(array_filter(
                    $record['hours'],
                    fn($row) => !(is_numeric($row['visit_hour'] ?? null) && $row['visit_hour'] > 23)
                ));
            }

            if (is_array($record['er_levels'] ?? null)) {
                $record['er_levels'] = $this->normalizeErLevels($record['er_levels']);
            }

            return $record;
        }, $request->input('records'));

        foreach ($input as $record) {
            Validator::make($record, $rules)->validate();
        }

        $hospcode = $hospital->hospcode;
        $now = now();
        $dates = [];
        $daily = [];
        $hours = [];
        $erDates = [];
        $erLevels = [];
        // รายห้องตรวจ: agent รุ่นเก่าไม่ส่ง จึงแทนที่เฉพาะวันที่มี field นี้
        $roomTables = ['departments' => 'opd_waiting_dep', 'department_hours' => 'opd_waiting_dep_hour'];
        $roomDates = [];
        $roomRows = [];
        $rooms = [];

        // วันที่ซ้ำใน payload: รายการหลังทับรายการแรก
        $records = collect($input)->keyBy('vstdate');

        foreach ($records as $vstdate => $record) {
            $dates[] = $vstdate;
            $base = ['hospcode' => $hospcode, 'vstdate' => $vstdate, 'created_at' => $now, 'updated_at' => $now];

            foreach ($roomTables as $field => $table) {
                if (!isset($record[$field])) {
                    continue;
                }
                $roomDates[$table][] = $vstdate;
                foreach ($this->departmentRows($record[$field], $field, $field === 'department_hours') as $row) {
                    if ($row['depname'] !== '') {
                        $rooms[$row['depcode']] = [
                            'hospcode' => $hospcode, 'depcode' => $row['depcode'], 'depname' => $row['depname'],
                            'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                    unset($row['depname']);
                    $roomRows[$table][] = $base + $row;
                }
            }

            if (is_array($record['er_levels'] ?? null)) {
                $erDates[] = $vstdate;
                foreach ($record['er_levels'] as $row) {
                    $erLevels["{$vstdate}|{$row['er_level']}"] = $base + $this->erSummary($row);
                }
            }

            foreach ($record['daily'] as $row) {
                $daily["{$vstdate}|{$row['dept_type']}"] = $base + $this->summary($row);
            }

            foreach ($record['hours'] as $row) {
                $hours["{$vstdate}|{$row['visit_hour']}|{$row['dept_type']}"] = $base
                    + ['visit_hour' => $row['visit_hour']]
                    + $this->summary($row);
            }
        }

        DB::transaction(function () use ($hospcode, $dates, $daily, $hours, $erDates, $erLevels, $roomDates, $roomRows, $rooms) {
            foreach (['opd_waiting_time' => $daily, 'opd_waiting_hour' => $hours] as $table => $rows) {
                DB::table($table)->where('hospcode', $hospcode)->whereIn('vstdate', $dates)->delete();

                foreach (array_chunk($this->fit($table, array_values($rows)), 500) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }

            // ถ้ายังไม่ได้ Upgrade Structure ให้ข้ามข้อมูล ER ตามความรุนแรง แต่ยังรับข้อมูลส่วนอื่นตามเดิม
            if ($erDates && Schema::hasTable('er_waiting_time')) {
                DB::table('er_waiting_time')->where('hospcode', $hospcode)->whereIn('vstdate', $erDates)->delete();

                foreach (array_chunk($this->fitEr(array_values($erLevels)), 500) as $chunk) {
                    DB::table('er_waiting_time')->insert($chunk);
                }
            }

            // ยังไม่ได้ Upgrade Structure: ข้ามข้อมูลรายห้องตรวจเช่นเดียวกับ ER
            foreach ($roomDates as $table => $days) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                DB::table($table)->where('hospcode', $hospcode)->whereIn('vstdate', $days)->delete();

                foreach (array_chunk($this->fit($table, $roomRows[$table] ?? []), 500) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }

            // เพิ่มห้องใหม่ / อัปเดตชื่อ โดยไม่แตะการจับคู่คลินิก (clinic_code)
            $deptTable = Schema::hasTable('master_department') ? 'master_department' : 'clinic_department';
            if ($rooms && Schema::hasTable($deptTable)) {
                DB::table($deptTable)->upsert(array_values($rooms), ['hospcode', 'depcode'], ['depname', 'updated_at']);
            }
        });

        return response()->json([
            'hospcode' => $hospcode,
            'days' => count($dates),
            'daily_rows' => count($daily),
            'hour_rows' => count($hours),
        ]);
    }
}
