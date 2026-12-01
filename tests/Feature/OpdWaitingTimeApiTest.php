<?php

namespace Tests\Feature;

use App\Models\Hospital;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OpdWaitingTimeApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // ใช้ SQLite ในหน่วยความจำเท่านั้น ไม่แตะฐานข้อมูลจริง
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        // APP_URL อาจมี sub-path (เช่น /aopod) ซึ่งทำให้ route ในเทสต์เป็น 404
        URL::forceRootUrl('http://localhost');

        (require database_path('migrations/2026_12_01_000002_create_opd_waiting_time_tables.php'))->up();
    }

    private function actingAsHospital(string $hospcode): void
    {
        $hospital = new Hospital(['hospcode' => $hospcode]);
        $hospital->id = (int) $hospcode;
        Sanctum::actingAs($hospital, ['ingest']);
    }

    private function day(array $daily, array $hours = []): array
    {
        return ['records' => [['vstdate' => '2026-12-01', 'daily' => $daily, 'hours' => $hours]]];
    }

    public function test_resending_a_day_replaces_only_that_hospitals_rows(): void
    {
        $this->actingAsHospital('10985');
        $this->postJson('/api/opd_waiting_time', $this->day(
            [['dept_type' => 'OPD', 'visit_total' => 5]],
        ))->assertOk();

        $this->actingAsHospital('10703');
        $this->postJson('/api/opd_waiting_time', $this->day(
            [['dept_type' => 'OPD', 'visit_total' => 10, 'total_sum' => 600.5, 'total_cnt' => 9]],
            [['dept_type' => 'OPD', 'visit_hour' => 23, 'visit_total' => 10, 'wait_doctor_sum' => 250.5, 'wait_doctor_cnt' => 9]],
        ))->assertOk();
        $this->assertEquals(250.5, DB::table('opd_waiting_hour')->where('visit_hour', 23)->value('wait_doctor_sum'));

        $this->postJson('/api/opd_waiting_time', $this->day(
            [['dept_type' => 'ER', 'visit_total' => 2]],
        ))->assertOk()->assertJson(['hospcode' => '10703', 'daily_rows' => 1, 'hour_rows' => 0]);

        $this->assertSame(['ER'], DB::table('opd_waiting_time')->where('hospcode', '10703')->pluck('dept_type')->all());
        $this->assertSame(0, DB::table('opd_waiting_hour')->where('hospcode', '10703')->count());
        $this->assertSame(1, DB::table('opd_waiting_time')->where('hospcode', '10985')->count());
    }

    public function test_hour_beyond_23_is_skipped_without_rejecting_the_day(): void
    {
        $this->actingAsHospital('10966');
        $row = ['dept_type' => 'OPD', 'visit_total' => 1];

        $this->postJson('/api/opd_waiting_time', $this->day(
            [['dept_type' => 'OPD', 'visit_total' => 2]],
            [$row + ['visit_hour' => 8], $row + ['visit_hour' => 24]]
        ))->assertOk()->assertJsonPath('hour_rows', 1);

        $this->assertSame([8], DB::table('opd_waiting_hour')->pluck('visit_hour')->map(fn($h) => (int) $h)->all());
        $this->assertEquals(2, DB::table('opd_waiting_time')->value('visit_total'));
    }

    public function test_invalid_department_is_rejected(): void
    {
        $this->actingAsHospital('10703');

        $this->postJson('/api/opd_waiting_time', $this->day(
            [['dept_type' => 'IPD', 'visit_total' => 1]],
        ))->assertStatus(422);

        $this->assertSame(0, DB::table('opd_waiting_time')->count());
    }
}
