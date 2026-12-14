<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ระยะเวลารอคอย OPD แยกห้องตรวจ: รับข้อมูล, จับคู่คลินิก และรายงาน */
class OpdWaitingClinicTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // ใช้ SQLite ในหน่วยความจำเท่านั้น ไม่แตะฐานข้อมูลจริง
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        DB::purge('sqlite');
        URL::forceRootUrl('http://localhost');

        foreach ([
            '2026_12_01_000001_create_hospital_config_and_add_hosxp_version',
            '2026_12_01_000002_create_opd_waiting_time_tables',
            '2026_12_02_000001_create_er_waiting_time_table',
            '2026_12_08_000001_create_opd_waiting_clinic_tables',
            '2026_12_09_000001_add_total_over2h_to_opd_waiting_tables',
        ] as $name) {
            (require database_path("migrations/{$name}.php"))->up();
        }
        Schema::create('budget_year', function (Blueprint $table) {
            $table->integer('LEAVE_YEAR_ID');
            $table->date('DATE_BEGIN');
            $table->date('DATE_END');
        });
        Schema::create('main_setting', function (Blueprint $table) {
            $table->string('name')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        DB::table('budget_year')->insert(['LEAVE_YEAR_ID' => 2570, 'DATE_BEGIN' => '2026-10-01', 'DATE_END' => '2027-09-30']);
        DB::table('hospital_config')->insert(['hospcode' => '10989', 'hospname' => 'รพ.ทดสอบ', 'hosxp_version' => 'xe4']);
    }

    private function actingAsAdmin(string $role = 'admin'): void
    {
        $user = new User();
        $user->forceFill(['id' => 1, 'role' => $role]);
        $this->actingAs($user, 'web');
    }

    private function room(string $depcode, int $visits, float $minutes, array $more = []): array
    {
        return $more + [
            'depcode' => $depcode, 'depname' => "ห้อง $depcode", 'dept_type' => 'OPD',
            'visit_total' => $visits, 'total_sum' => $visits * $minutes, 'total_cnt' => $visits,
        ];
    }

    /** ส่งหนึ่งวันแบบเดียวกับ agent: ยอด OPD เดิม (ทุกห้อง) + รายห้อง + รายห้องรายชั่วโมง */
    private function send(array $rooms, string $date = '2026-11-02', bool $withRooms = true)
    {
        $hospital = new Hospital(['hospcode' => '10989']);
        $hospital->id = 10989;
        Sanctum::actingAs($hospital, ['ingest']);

        $sum = fn(string $key) => array_sum(array_column($rooms, $key));
        $record = [
            'vstdate' => $date,
            'daily' => [
                ['dept_type' => 'OPD', 'visit_total' => $sum('visit_total'), 'total_sum' => $sum('total_sum'), 'total_cnt' => $sum('total_cnt')],
                ['dept_type' => 'ER', 'visit_total' => 3],
            ],
            'hours' => [],
        ];
        if ($withRooms) {
            $record['departments'] = $rooms;
            $record['department_hours'] = array_map(fn($r) => $r + ['visit_hour' => 8], $rooms);
        }

        $response = $this->postJson('/api/opd_waiting_time', ['records' => [$record]]);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    private function report(string $query = '')
    {
        return $this->getJson('/web/opd/waiting-data?budget_year=2570&month=11' . $query)->assertOk();
    }

    private function opd(array $rows): array
    {
        return array_values(array_filter($rows, fn($r) => $r['dept_type'] === 'OPD'));
    }

    private function map(array $mapping): void
    {
        $this->actingAsAdmin();
        $this->putJson('/manage/clinics/departments', [
            'hospcode' => '10989',
            'departments' => array_map(fn($dep, $code) => ['depcode' => (string) $dep, 'clinic_code' => $code], array_keys($mapping), $mapping),
        ])->assertOk();
    }

    public function test_rooms_are_stored_and_new_rooms_start_unmapped(): void
    {
        $this->send([$this->room('010', 8, 60), $this->room('025', 2, 120)])->assertOk();

        $this->assertSame(['010', '025'], DB::table('opd_waiting_dep')->orderBy('depcode')->pluck('depcode')->all());
        $this->assertSame(2, DB::table('opd_waiting_dep_hour')->count());
        $this->assertSame([null, null], DB::table('clinic_department')->pluck('clinic_code')->all());

        // ส่งวันเดิมซ้ำ: แทนที่ ชื่อห้องอัปเดต และการจับคู่ยังอยู่
        $this->map(['010' => 'GOPD']);
        $this->send([$this->room('010', 5, 60, ['depname' => 'ชื่อใหม่'])])->assertOk();

        $this->assertSame(1, DB::table('opd_waiting_dep')->count());
        $kept = DB::table('clinic_department')->where('depcode', '010')->first();
        $this->assertSame(['ชื่อใหม่', 'GOPD'], [$kept->depname, $kept->clinic_code]);
    }

    public function test_agent_without_room_fields_keeps_the_stored_rooms(): void
    {
        $this->send([$this->room('010', 8, 60)])->assertOk();
        $this->send([$this->room('010', 8, 60)], withRooms: false)->assertOk();

        $this->assertSame(1, DB::table('opd_waiting_dep')->count());
        $this->assertSame(1, DB::table('opd_waiting_dep_hour')->count());
    }

    public function test_bad_room_rows_are_rejected_and_hour_over_23_is_skipped(): void
    {
        $this->send([$this->room('', 1, 10)])->assertStatus(422);
        $this->send([$this->room('010', -1, 10)])->assertStatus(422);
        $this->assertSame(0, DB::table('opd_waiting_dep')->count());

        $this->send([$this->room('010', 1, 10, ['visit_hour' => 24])])->assertOk();
        $this->assertSame(1, DB::table('opd_waiting_dep')->count());
    }

    public function test_a_week_of_a_busy_hospital_is_ingested_quickly(): void
    {
        $rooms = [];
        for ($i = 0; $i < 60; $i++) {
            $rooms[] = $this->room("R$i", 5, 30);
        }
        $records = [];
        for ($day = 1; $day <= 7; $day++) {
            $hours = [];
            for ($hour = 6; $hour < 18; $hour++) {
                foreach ($rooms as $room) {
                    $hours[] = $room + ['visit_hour' => $hour];
                }
            }
            $records[] = ['vstdate' => "2026-11-0$day", 'daily' => [], 'hours' => [], 'departments' => $rooms, 'department_hours' => $hours];
        }
        $hospital = new Hospital(['hospcode' => '10989']);
        $hospital->id = 10989;
        Sanctum::actingAs($hospital, ['ingest']);

        $began = microtime(true);
        $this->postJson('/api/opd_waiting_time', ['records' => $records])->assertOk();

        $this->assertLessThan(10, microtime(true) - $began);
        $this->assertSame(5040, DB::table('opd_waiting_dep_hour')->count());
    }

    public function test_report_is_unchanged_while_the_switch_is_off(): void
    {
        $this->send([$this->room('010', 8, 60), $this->room('025', 2, 120)])->assertOk();

        $json = $this->report();

        $this->assertFalse($json->json('by_clinic'));
        $this->assertEquals(10, $this->opd($json->json('history.rows'))[0]['visit_total']);
        $this->assertSame([], $json->json('history.rooms'));
    }

    public function test_report_by_clinic_counts_only_mapped_rooms_and_follows_the_mapping(): void
    {
        $this->send([$this->room('010', 8, 60), $this->room('025', 2, 120), $this->room('044', 5, 10)])->assertOk();
        $this->map(['010' => 'GOPD', '025' => 'NCD']);
        $this->putJson('/manage/clinics/report', ['enabled' => true])->assertOk();

        $json = $this->report();
        $this->assertTrue($json->json('by_clinic'));
        foreach (['history.rows', 'history.hours'] as $path) {
            $visits = collect($this->opd($json->json($path)))->pluck('visit_total', 'clinic_code')->map(fn($v) => (int) $v)->sortKeys()->all();
            $this->assertSame(['GOPD' => 8, 'NCD' => 2], $visits, $path);
        }
        $this->assertSame(['010', '025'], array_column($json->json('history.rooms'), 'depcode'));
        $this->assertEqualsCanonicalizing(['GOPD', 'NCD'], $json->json('mapped.10989'));
        // ER ยังมาจากตารางเดิม ไม่ขึ้นกับการจับคู่
        $er = array_values(array_filter($json->json('history.rows'), fn($r) => $r['dept_type'] === 'ER'));
        $this->assertEquals(3, $er[0]['visit_total']);

        // เปลี่ยนการจับคู่: ตัวเลขย้อนหลังเปลี่ยนทันที
        $this->map(['025' => null, '044' => 'NCD']);
        $ncd = collect($this->opd($this->report()->json('history.rows')))->firstWhere('clinic_code', 'NCD');
        $this->assertEquals(5, $ncd['visit_total']);

        // ใช้ตัวกรองประเภทวันเดิม (2026-11-02 เป็นวันจันทร์)
        $this->assertSame([], $this->opd($this->report('&day_type=off')->json('history.rows')));

        $this->actingAsAdmin();
        $this->putJson('/manage/clinics/report', ['enabled' => false])->assertOk();
        $this->assertEquals(15, $this->opd($this->report()->json('history.rows'))[0]['visit_total']);
    }

    public function test_admin_manages_clinics_and_deleting_one_unmaps_its_rooms(): void
    {
        $today = now()->toDateString();
        $this->send([$this->room('010', 2, 60), $this->room('025', 9, 60)], $today)->assertOk();
        $this->actingAsAdmin();

        $this->postJson('/manage/clinics/groups', ['clinic_name' => 'ทันตกรรม'])->assertOk();
        $this->putJson('/manage/clinics/groups/C1', ['clinic_name' => 'ฟัน'])->assertOk();
        $this->map(['010' => 'C1']);
        $this->putJson('/manage/clinics/departments', ['hospcode' => '10989', 'departments' => [['depcode' => '010', 'clinic_code' => 'NOPE']]])
            ->assertStatus(422);

        // หน้าต่างตั้งค่าคลินิกขอเฉพาะค่ากลาง ไม่ระบุ รพ.
        $this->getJson('/manage/clinics/departments')->assertOk()->assertJsonPath('departments', [])->assertJsonStructure(['clinics', 'report_enabled']);

        $json = $this->getJson('/manage/clinics/departments?hospcode=10989')->assertOk();
        $this->assertSame(['General OPD', 'NCDs', 'Specialty Clinic', 'ฟัน'], array_column($json->json('clinics'), 'clinic_name'));
        $this->assertSame(['025', '010'], array_column($json->json('departments'), 'depcode')); // เรียงตาม visit
        $this->assertSame('C1', $json->json('departments.1.clinic_code'));

        $this->deleteJson('/manage/clinics/groups/C1')->assertOk();
        $this->assertSame(0, DB::table('clinic_department')->whereNotNull('clinic_code')->count());
    }

    public function test_visits_over_two_hours_are_summed_only_from_agents_that_send_it(): void
    {
        // วันที่ 2 agent ใหม่ส่งจำนวนที่เกิน 2 ชม. ส่วนวันที่ 3 มาจาก agent รุ่นเก่า
        $this->send([$this->room('010', 8, 90, ['total_over2h' => 2])])->assertOk();
        $this->send([$this->room('010', 4, 90)], '2026-11-03')->assertOk();
        $this->send([$this->room('010', 1, 90, ['total_over2h' => -1])], '2026-11-04')->assertStatus(422);
        $this->assertNull(DB::table('opd_waiting_dep')->whereDate('vstdate', '2026-11-03')->value('total_over2h'));
        $this->map(['010' => 'GOPD']);
        $this->putJson('/manage/clinics/report', ['enabled' => true])->assertOk();

        $json = $this->report();
        $rows = collect($this->opd($json->json('history.rows')));
        $this->assertEquals([2, 8], [$rows->sum('total_over2h'), $rows->sum('total_over2h_base')]);
        $room = $json->json('history.rooms.0');
        $this->assertEquals([2, 8, 12], [$room['total_over2h'], $room['total_over2h_base'], $room['total_cnt']]);
    }

    public function test_data_is_still_accepted_before_the_new_column_exists(): void
    {
        (require database_path('migrations/2026_12_09_000001_add_total_over2h_to_opd_waiting_tables.php'))->down();

        $this->send([$this->room('010', 8, 90, ['total_over2h' => 2])])->assertOk();

        $this->assertSame(1, DB::table('opd_waiting_dep')->count());
        $this->assertArrayNotHasKey('total_over2h', $this->report()->json('history.rows.0'));
    }

    public function test_only_admin_can_change_mapping(): void
    {
        $this->actingAsAdmin('user');

        $this->get('/manage/clinics/departments?hospcode=10989')->assertRedirect();
        $this->put('/manage/clinics/report', ['enabled' => true])->assertRedirect();
        $this->assertSame(0, DB::table('main_setting')->count());
    }

    public function test_per_date_fallback_keeps_older_days_without_room_rows_while_excluding_unmapped_rooms(): void
    {
        // วันที่ 1: agent รุ่นเก่ายังไม่ส่งรายห้อง (มีเฉพาะ opd_waiting_time)
        $this->send([$this->room('010', 20, 40)], '2026-11-01', withRooms: false)->assertOk();
        // วันที่ 2: agent รุ่นใหม่ส่งรายห้องครบ (010 จับคู่แล้ว, 044 ไม่นับ)
        $this->send([$this->room('010', 8, 60), $this->room('044', 5, 10)], '2026-11-02', withRooms: true)->assertOk();
        // วันที่ 3: agent รุ่นใหม่ส่งรายห้อง แต่มีเฉพาะห้อง 044 ที่ตั้งเป็น "ไม่นับ"
        $this->send([$this->room('044', 3, 15)], '2026-11-03', withRooms: true)->assertOk();

        $this->map(['010' => 'GOPD']);
        $this->putJson('/manage/clinics/report', ['enabled' => true])->assertOk();

        $opd = collect($this->opd($this->report()->json('history.rows')))->keyBy('period');
        // วันที่ 1 ต้อง fallback จาก opd_waiting_time ได้ (20 ราย)
        $this->assertEquals(20, $opd['2026-11-01']['visit_total']);
        $this->assertNull($opd['2026-11-01']['clinic_code']);
        // วันที่ 2 นับเฉพาะห้อง 010 ที่จับคู่แล้ว (8 ราย ไม่ใช่ 13)
        $this->assertEquals(8, $opd['2026-11-02']['visit_total']);
        $this->assertSame('GOPD', $opd['2026-11-02']['clinic_code']);
        // วันที่ 3 มีข้อมูลรายห้องแล้วแต่เป็นห้องไม่นับทั้งหมด ต้องไม่ fallback กลับไปนับห้องไม่นับ
        $this->assertFalse($opd->has('2026-11-03'));
    }
}
