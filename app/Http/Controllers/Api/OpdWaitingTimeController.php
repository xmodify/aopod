<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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

        $rules = [
            'records' => ['required', 'array', 'min:1'],
            'records.*.vstdate' => ['required', 'date_format:Y-m-d'],
            'records.*.daily' => ['present', 'array'],
            'records.*.daily.*.dept_type' => ['required', 'in:OPD,ER'],
            'records.*.daily.*.visit_total' => ['required', 'integer', 'min:0'],
            'records.*.hours' => ['present', 'array'],
            'records.*.hours.*.dept_type' => ['required', 'in:OPD,ER'],
            'records.*.hours.*.visit_hour' => ['required', 'integer', 'between:0,23'],
            'records.*.hours.*.visit_total' => ['required', 'integer', 'min:0'],
        ];
        foreach (['daily', 'hours'] as $set) {
            foreach (self::STEPS as $step) {
                $rules["records.*.{$set}.*.{$step}_sum"] = ['nullable', 'numeric', 'min:0'];
                $rules["records.*.{$set}.*.{$step}_cnt"] = ['nullable', 'integer', 'min:0'];
            }
        }
        $request->validate($rules);

        $hospcode = $hospital->hospcode;
        $now = now();
        $dates = [];
        $daily = [];
        $hours = [];

        // วันที่ซ้ำใน payload: รายการหลังทับรายการแรก
        $records = collect($request->input('records'))->keyBy('vstdate');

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
