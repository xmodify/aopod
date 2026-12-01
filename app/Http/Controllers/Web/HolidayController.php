<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/** ปฏิทินวันหยุดราชการ ใช้แยกวันทำการ/วันหยุดในรายงาน (สิทธิ์ admin กำหนดที่ route) */
class HolidayController extends Controller
{
    /** ปฏิทินสาธารณะ "วันหยุดในประเทศไทย" ของ Google อาจไม่ครบ จึงต้องตรวจก่อนบันทึกและกรอกเองได้ */
    public const SOURCE_URL = 'https://calendar.google.com/calendar/ical/th.th.official%23holiday%40group.v.calendar.google.com/public/basic.ics';

    private function ensureTable(): void
    {
        abort_unless(Schema::hasTable('holiday'), 503, 'ยังไม่มีตาราง holiday กรุณากด Upgrade Structure');
    }

    private function year(Request $request): int
    {
        return (int) $request->validate(['year' => ['required', 'integer', 'between:2015,2100']])['year'];
    }

    private function ofYear(int $year)
    {
        return DB::table('holiday')->whereBetween('holiday_date', ["$year-01-01", "$year-12-31"])->orderBy('holiday_date');
    }

    public function index(Request $request)
    {
        $this->ensureTable();

        return response()->json([
            'holidays' => $this->ofYear($this->year($request))->get(['holiday_date', 'name', 'source'])
                ->map(fn($h) => ['date' => substr($h->holiday_date, 0, 10), 'name' => $h->name, 'source' => $h->source]),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureTable();
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:255'],
        ]);
        $this->save($data['date'], $data['name'], 'manual');

        return response()->json(['message' => 'บันทึกวันหยุดแล้ว']);
    }

    public function destroy(string $date)
    {
        $this->ensureTable();
        DB::table('holiday')->where('holiday_date', $date)->delete();

        return response()->json(['message' => 'ลบวันหยุดแล้ว']);
    }

    /** ดึงรายการของปีมาให้ตรวจ ยังไม่บันทึก */
    public function preview(Request $request)
    {
        $this->ensureTable();
        $year = $this->year($request);

        try {
            // PHP บน Windows บางชุดไม่มีไฟล์ใบรับรอง จึงให้ใช้ของระบบปฏิบัติการด้วย (ยังตรวจใบรับรองตามปกติ)
            $options = defined('CURLSSLOPT_NATIVE_CA') ? ['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]] : [];
            $response = Http::timeout(30)->withOptions($options)->get(self::SOURCE_URL);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'เชื่อมต่อปฏิทินออนไลน์ไม่ได้: ' . $e->getMessage()], 502);
        }
        if (!$response->successful()) {
            return response()->json(['message' => 'ปฏิทินออนไลน์ตอบกลับ HTTP ' . $response->status()], 502);
        }

        $existing = $this->ofYear($year)->pluck('source', 'holiday_date')
            ->mapWithKeys(fn($source, $date) => [substr($date, 0, 10) => $source]);

        $holidays = collect($this->parseIcs($response->body(), $year))
            ->map(fn($name, $date) => ['date' => $date, 'name' => $name, 'existing' => $existing[$date] ?? null])
            ->values();

        return response()->json(['holidays' => $holidays]);
    }

    /** บันทึกรายการที่เลือกจากการดึง ไม่ทับรายการที่กรอกเอง */
    public function import(Request $request)
    {
        $this->ensureTable();
        $data = $request->validate([
            'holidays' => ['required', 'array', 'min:1', 'max:100'],
            'holidays.*.date' => ['required', 'date_format:Y-m-d'],
            'holidays.*.name' => ['required', 'string', 'max:255'],
        ]);

        $saved = 0;
        foreach ($data['holidays'] as $row) {
            if (DB::table('holiday')->where('holiday_date', $row['date'])->where('source', 'manual')->exists()) {
                continue;
            }
            $this->save($row['date'], $row['name'], 'download');
            $saved++;
        }

        return response()->json(['message' => "บันทึกวันหยุด $saved รายการ"]);
    }

    private function save(string $date, string $name, string $source): void
    {
        $values = ['name' => $name, 'source' => $source, 'updated_at' => now()];

        if (DB::table('holiday')->where('holiday_date', $date)->exists()) {
            DB::table('holiday')->where('holiday_date', $date)->update($values);
        } else {
            DB::table('holiday')->insert($values + ['holiday_date' => $date, 'created_at' => now()]);
        }
    }

    /** อ่านเฉพาะวันที่และชื่อจากไฟล์ iCalendar คืนค่า [Y-m-d => ชื่อ] เรียงตามวันที่ */
    private function parseIcs(string $ics, int $year): array
    {
        // บรรทัดที่ยาวถูกตัดและขึ้นต้นด้วยช่องว่าง ต่อกลับก่อน
        $ics = preg_replace('/\r?\n[ \t]/', '', $ics);
        $holidays = [];

        foreach (array_slice(explode('BEGIN:VEVENT', $ics), 1) as $event) {
            if (!preg_match('/^DTSTART[^:\r\n]*:(\d{4})(\d{2})(\d{2})/m', $event, $d) || (int) $d[1] !== $year
                || !preg_match('/^SUMMARY[^:\r\n]*:(.*)$/m', $event, $s)) {
                continue;
            }
            $name = str_replace(['\\,', '\\;', '\\n', "\u{200B}"], [',', ';', ' ', ''], trim($s[1]));
            $date = "$d[1]-$d[2]-$d[3]";
            $holidays[$date] = mb_substr(isset($holidays[$date]) ? $holidays[$date] . ' / ' . $name : $name, 0, 255);
        }
        ksort($holidays);

        return $holidays;
    }
}
