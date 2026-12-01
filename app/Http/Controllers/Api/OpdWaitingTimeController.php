<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OpdWaitingTimeController extends Controller
{
    private const STEPS = ['register', 'wait_screen', 'screen', 'wait_doctor', 'doctor', 'rx', 'lab', 'xray', 'total'];

    /** คอลัมน์สรุปที่ตารางรายวันและรายชั่วโมงมีเหมือนกัน */
    private function summary(array $row): array
    {
        $values = ['dept_type' => $row['dept_type'], 'visit_total' => $row['visit_total']];
        foreach (self::STEPS as $step) {
            $values["{$step}_sum"] = $row["{$step}_sum"] ?? 0;
            $values["{$step}_cnt"] = $row["{$step}_cnt"] ?? 0;
        }

        return $values;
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

        // วันที่ซ้ำใน payload: รายการหลังทับรายการแรก
        $records = collect($input)->keyBy('vstdate');

        foreach ($records as $vstdate => $record) {
            $dates[] = $vstdate;
            $base = ['hospcode' => $hospcode, 'vstdate' => $vstdate, 'created_at' => $now, 'updated_at' => $now];

            foreach ($record['daily'] as $row) {
                $daily["{$vstdate}|{$row['dept_type']}"] = $base + $this->summary($row);
            }

            foreach ($record['hours'] as $row) {
                $hours["{$vstdate}|{$row['visit_hour']}|{$row['dept_type']}"] = $base
                    + ['visit_hour' => $row['visit_hour']]
                    + $this->summary($row);
            }
        }

        DB::transaction(function () use ($hospcode, $dates, $daily, $hours) {
            foreach (['opd_waiting_time' => $daily, 'opd_waiting_hour' => $hours] as $table => $rows) {
                DB::table($table)->where('hospcode', $hospcode)->whereIn('vstdate', $dates)->delete();

                foreach (array_chunk(array_values($rows), 500) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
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
