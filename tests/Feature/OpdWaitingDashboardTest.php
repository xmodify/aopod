<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class OpdWaitingDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // ใช้ SQLite ในหน่วยความจำเท่านั้น ไม่แตะฐานข้อมูลจริง
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        URL::forceRootUrl('http://localhost');

        foreach (['000001_create_hospital_config_and_add_hosxp_version', '000002_create_opd_waiting_time_tables'] as $name) {
            (require database_path("migrations/2026_12_01_{$name}.php"))->up();
        }
        Schema::create('budget_year', function (Blueprint $table) {
            $table->integer('LEAVE_YEAR_ID');
            $table->date('DATE_BEGIN');
            $table->date('DATE_END');
        });
        DB::table('budget_year')->insert(['LEAVE_YEAR_ID' => 2570, 'DATE_BEGIN' => '2026-10-01', 'DATE_END' => '2027-09-30']);
        DB::table('hospital_config')->insert(['hospcode' => '10989', 'hospname' => 'รพ.ทดสอบ', 'hosxp_version' => 'xe4']);

        foreach (['2026-10-05', '2026-11-01', '2026-11-02'] as $date) {
            DB::table('opd_waiting_time')->insert([
                'hospcode' => '10989', 'vstdate' => $date, 'dept_type' => 'OPD',
                'visit_total' => 10, 'total_sum' => 100, 'total_cnt' => 4,
            ]);
        }
    }

    public function test_whole_year_is_grouped_by_month(): void
    {
        $history = $this->getJson('/web/opd/waiting-data?budget_year=2570')->assertOk()->json('history');

        $this->assertSame('month', $history['unit']);
        $this->assertSame(['2026-10', '2026-11'], array_column($history['rows'], 'period'));
        $this->assertEquals(200, $history['rows'][1]['total_sum']);
        $this->assertEquals(8, $history['rows'][1]['total_cnt']);
    }

    public function test_selected_month_is_daily_in_the_right_calendar_year(): void
    {
        $history = $this->getJson('/web/opd/waiting-data?budget_year=2570&month=11')->assertOk()->json('history');
        $this->assertSame(['2026-11-01', '2026-11-30', 'day'], [$history['start'], $history['end'], $history['unit']]);
        $this->assertSame(['2026-11-01', '2026-11-02'], array_column($history['rows'], 'period'));

        $this->getJson('/web/opd/waiting-data?budget_year=2570&month=2')
            ->assertOk()
            ->assertJsonPath('history.start', '2027-02-01')
            ->assertJsonPath('history.end', '2027-02-28');
    }

    public function test_previous_period_is_the_month_or_budget_year_before(): void
    {
        $month = $this->getJson('/web/opd/waiting-data?budget_year=2570&month=11')->assertOk()->json('previous');
        $this->assertSame(['2026-10-01', '2026-10-31'], [$month['start'], $month['end']]);
        $this->assertEquals(100, $month['rows'][0]['total_sum']);

        $year = $this->getJson('/web/opd/waiting-data?budget_year=2570')->assertOk()->json('previous');
        $this->assertSame(['2025-10-01', '2026-09-30'], [$year['start'], $year['end']]);
        $this->assertSame([], $year['rows']);
    }

    public function test_day_type_separates_working_days_from_weekends_and_holidays(): void
    {
        // 2026-11-01 เป็นวันอาทิตย์, 2026-11-02 เป็นวันจันทร์
        $url = '/web/opd/waiting-data?budget_year=2570&month=11&day_type=';
        $periods = fn(string $type) => array_column($this->getJson($url . $type)->assertOk()->json('history.rows'), 'period');

        // ยังไม่มีตาราง holiday: แยกได้เฉพาะเสาร์อาทิตย์
        $this->assertSame(['2026-11-02'], $periods('work'));
        $this->assertSame(['2026-11-01'], $periods('off'));

        (require database_path('migrations/2026_12_02_000001_create_holiday_table.php'))->up();
        DB::table('holiday')->insert(['holiday_date' => '2026-11-02', 'name' => 'วันหยุดทดสอบ']);

        $this->assertSame([], $periods('work'));
        $this->assertSame(['2026-11-01', '2026-11-02'], $periods('off'));
        $this->assertSame(['2026-11-01', '2026-11-02'], $periods('all'));
        $this->getJson($url . 'xx')->assertStatus(422);
    }

    public function test_today_includes_its_own_hourly_rows(): void
    {
        $today = now()->toDateString();
        DB::table('opd_waiting_hour')->insert([
            ['hospcode' => '10989', 'vstdate' => $today, 'visit_hour' => 8, 'dept_type' => 'OPD', 'visit_total' => 5],
            ['hospcode' => '10989', 'vstdate' => '2020-01-01', 'visit_hour' => 9, 'dept_type' => 'OPD', 'visit_total' => 7],
        ]);

        $hours = $this->getJson('/web/opd/waiting-data?budget_year=2570')->assertOk()->json('today.hours');

        $this->assertCount(1, $hours);
        $this->assertEquals(8, $hours[0]['visit_hour']);
    }

    public function test_history_hours_follow_the_selected_period(): void
    {
        foreach (['2026-11-01', '2026-11-02'] as $date) {
            DB::table('opd_waiting_hour')->insert(['hospcode' => '10989', 'vstdate' => $date, 'visit_hour' => 20, 'dept_type' => 'OPD', 'visit_total' => 3]);
        }

        $year = $this->getJson('/web/opd/waiting-data?budget_year=2570')->assertOk()->json('history.hours');
        $this->assertSame(['2026-11'], array_column($year, 'period'));
        $this->assertEquals(6, $year[0]['visit_total']);

        $month = $this->getJson('/web/opd/waiting-data?budget_year=2570&month=11')->assertOk()->json('history.hours');
        $this->assertEqualsCanonicalizing(['2026-11-01', '2026-11-02'], array_column($month, 'period'));
    }

    public function test_bad_parameters_are_rejected(): void
    {
        $this->getJson('/web/opd/waiting-data?budget_year=2570&month=13')->assertStatus(422);
        $this->getJson('/web/opd/waiting-data?budget_year=1999')->assertStatus(404);
    }
}
