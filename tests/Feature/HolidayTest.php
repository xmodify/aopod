<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class HolidayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // ใช้ SQLite ในหน่วยความจำเท่านั้น ไม่แตะฐานข้อมูลจริง
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        URL::forceRootUrl('http://localhost');
        (require database_path('migrations/2026_12_02_000001_create_holiday_table.php'))->up();

        $admin = new User();
        $admin->forceFill(['id' => 1, 'role' => 'admin']);
        $this->actingAs($admin);
    }

    private function ics(): string
    {
        $event = fn(string $date, string $name) => "BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:$date\r\nSUMMARY:$name\r\nEND:VEVENT\r\n";

        return "BEGIN:VCALENDAR\r\n" . $event('20261023', 'วันปิยมหาราช') . $event('20261013', "วันที่ระลึก\r\n  ต่อบรรทัด")
            . $event('20271013', 'ปีอื่น') . "END:VCALENDAR\r\n";
    }

    public function test_download_previews_the_year_and_never_overwrites_manual_entries(): void
    {
        Http::fake(['calendar.google.com/*' => Http::response($this->ics())]);

        $this->postJson('/manage/settings/holidays', ['date' => '2026-10-23', 'name' => 'กรอกเอง'])->assertOk();

        $preview = $this->getJson('/manage/settings/holidays/preview?year=2026')->assertOk()->json('holidays');
        $this->assertSame(['2026-10-13', '2026-10-23'], array_column($preview, 'date'));
        $this->assertSame('วันที่ระลึก ต่อบรรทัด', $preview[0]['name']);
        $this->assertSame('manual', $preview[1]['existing']);

        $this->postJson('/manage/settings/holidays/import', ['holidays' => $preview])->assertOk();

        $list = $this->getJson('/manage/settings/holidays?year=2026')->assertOk()->json('holidays');
        $this->assertSame(['download', 'manual'], array_column($list, 'source'));
        $this->assertSame('กรอกเอง', $list[1]['name']);

        $this->deleteJson('/manage/settings/holidays/2026-10-13')->assertOk();
        $this->assertSame(1, DB::table('holiday')->count());
    }

    public function test_only_admin_can_change_holidays(): void
    {
        $user = new User();
        $user->forceFill(['id' => 2, 'role' => 'user']);

        $this->actingAs($user)->postJson('/manage/settings/holidays', ['date' => '2026-10-23', 'name' => 'x']);

        $this->assertSame(0, DB::table('holiday')->count());
    }

    public function test_calendar_tab_renders(): void
    {
        $html = view('admin.settings_holiday')->render();

        $this->assertStringContainsString('ปฏิทินวันหยุดราชการ', $html);
        $this->assertStringContainsString('manage/settings/holidays/preview', $html);
    }
}
