<?php

namespace Tests\Feature;

use App\Models\Birth;
use App\Models\Death;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BirthDeathImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');
        URL::forceRootUrl('http://localhost');

        Schema::create('births', function (Blueprint $table) {
            $table->id();
            $table->string('prov', 10)->nullable();
            $table->string('amp', 10)->nullable();
            $table->string('tb', 10)->nullable();
            $table->string('sex', 2)->nullable();
            $table->integer('byear')->nullable()->index();
            $table->integer('bmon')->nullable();
            $table->integer('bdate')->nullable();
            $table->string('nat', 10)->nullable();
            $table->integer('no')->nullable();
            $table->integer('weight')->nullable();
            $table->integer('mage')->nullable();
            $table->string('ket', 10)->nullable();
            $table->integer('yptell')->nullable();
            $table->integer('mptell')->nullable();
            $table->integer('dptell')->nullable();
            $table->text('maddr')->nullable();
            $table->timestamps();
        });

        Schema::create('deaths', function (Blueprint $table) {
            $table->id();
            $table->string('pid', 13)->index();
            $table->string('sex', 2)->nullable();
            $table->integer('age')->nullable();
            $table->integer('ddate')->nullable();
            $table->integer('dmon')->nullable();
            $table->integer('dyear')->nullable()->index();
            $table->string('drcode', 10)->nullable();
            $table->string('hos_id', 10)->nullable();
            $table->string('lccaattmm', 15)->nullable();
            $table->string('ncause', 10)->nullable();
            $table->integer('bdate')->nullable();
            $table->integer('bmon')->nullable();
            $table->integer('byear')->nullable();
            $table->string('dplace', 50)->nullable();
            $table->string('ghos', 10)->nullable();
            $table->string('codepro', 10)->nullable();
            $table->timestamps();
        });
    }

    private function actingAsAdmin(): void
    {
        $user = new User();
        $user->forceFill(['id' => 1, 'role' => 'admin']);
        $this->actingAs($user, 'web');
    }

    private function makeExcel(array $headers, array $rows, string $name = 'import.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray($rows, null, 'A2');

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
        (new Xlsx($spreadsheet))->save($tmp);

        return new UploadedFile($tmp, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_birth_import_only_replaces_months_present_in_file_and_keeps_earlier_months(): void
    {
        $this->actingAsAdmin();
        $headers = ['prov', 'amp', 'tb', 'sex', 'bYear', 'bMon', 'bDate', 'nat', 'no', 'weight', 'mAge', 'ket', 'yPTell', 'mPTell', 'dPTell', 'maddr'];

        // 1. นำเข้า ม.ค.–ก.ย. (ลูกคนที่ 1, 2, 3)
        $janSep = $this->makeExcel($headers, [
            ['37', '01', '01', '1', 2569, 1, 5, '099', 1, 3100, 25, '3799', 2569, 1, 6, '10#1'],
            ['37', '01', '01', '2', 2569, 6, 12, '099', 2, 2900, 28, '3799', 2569, 6, 13, '20#2'],
            ['37', '02', '01', '1', 2569, 9, 20, '099', 3, 3300, 31, '3797', 2569, 9, 21, '30#3'],
        ], 'birth_jan_sep.xlsx');
        $this->post('/manage/birth-data/import', ['file' => $janSep])->assertOk()->assertJsonPath('success', true);
        $this->assertSame(3, Birth::count());

        // 2. นำเข้าเฉพาะ ต.ค. 2569 (มีลำดับบุตร no = 1, 2 เหมือนเดือนก่อนหน้า) — ต้องไม่ลบ ม.ค.–ก.ย.!
        $octOnly = $this->makeExcel($headers, [
            ['37', '01', '01', '2', 2569, 10, 1, '099', 1, 2600, 31, '3799', 2569, 10, 2, '40#4'],
            ['37', '01', '01', '1', 2569, 10, 1, '099', 1, 2600, 31, '3799', 2569, 10, 2, '40#4'], // แฝด
            ['37', '01', '01', '1', 2569, 10, 3, '099', 2, 3290, 23, '3799', 2569, 10, 4, '50#5'],
        ], 'birth_oct.xlsx');
        $this->post('/manage/birth-data/import', ['file' => $octOnly])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(6, Birth::count());
        $this->assertSame(1, Birth::where('byear', 2569)->where('bmon', 1)->count());
        $this->assertSame(1, Birth::where('byear', 2569)->where('bmon', 6)->count());
        $this->assertSame(1, Birth::where('byear', 2569)->where('bmon', 9)->count());
        $this->assertSame(3, Birth::where('byear', 2569)->where('bmon', 10)->count());

        // 3. นำเข้า ต.ค. ซ้ำ (แก้ไขเหลือ 2 รายการ) — แทนที่เฉพาะ ต.ค. ไม่เบิ้ล และ ม.ค.–ก.ย. ยังอยู่ครบ
        $octReload = $this->makeExcel($headers, [
            ['37', '01', '01', '2', 2569, 10, 1, '099', 1, 2650, 31, '3799', 2569, 10, 2, '40#4'],
            ['37', '01', '01', '1', 2569, 10, 3, '099', 2, 3290, 23, '3799', 2569, 10, 4, '50#5'],
        ], 'birth_oct_v2.xlsx');
        $this->post('/manage/birth-data/import', ['file' => $octReload])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(5, Birth::count());
        $this->assertSame(2, Birth::where('byear', 2569)->where('bmon', 10)->count());
        $this->assertSame(2650, Birth::where('byear', 2569)->where('bmon', 10)->where('no', 1)->value('weight'));
    }

    public function test_death_import_upserts_by_pid_and_preserves_other_months(): void
    {
        $this->actingAsAdmin();
        $headers = ['PID', 'SEX', 'AGE', 'DDATE', 'DMON', 'DYEAR', 'DRCODE', 'HOS_ID', 'LCCAATTMM', 'NCAUSE', 'BDATE', 'BMON', 'BYEAR', 'DPLACE', 'GHOS', 'CODEPRO'];

        // 1. นำเข้าเดือน ม.ค. 2569 (2 คน)
        $jan = $this->makeExcel($headers, [
            ['1111111111111', '1', 70, 5, 1, 2569, '3701', '0000', '37010101', 'R99', 1, 1, 2499, '37010000', '', '37'],
            ['2222222222222', '2', 65, 9, 1, 2569, '3701', '0000', '37010102', 'I10', 2, 2, 2504, '37010000', '', '37'],
        ], 'death_jan.xlsx');
        $this->post('/manage/death-data/import', ['file' => $jan])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['message' => 'นำเข้าข้อมูลการตายเรียบร้อยแล้วทั้งหมด 2 รายการ (เพิ่มใหม่ 2, อัปเดต 0)']);

        // 2. นำเข้าเฉพาะ ต.ค. 2569 + แก้ไขสาเหตุการตายของ PID 1111111111111 (และมี PID ซ้ำในไฟล์เอง)
        $oct = $this->makeExcel($headers, [
            ['1111111111111', '1', 70, 5, 1, 2569, '3701', '0000', '37010101', 'C719', 1, 1, 2499, '37010000', '', '37'],
            ['3333333333333', '2', 80, 10, 10, 2569, '3701', '0000', '37010103', 'G311', 3, 3, 2489, '37010000', '', '37'],
            ['3333333333333', '2', 81, 10, 10, 2569, '3701', '0000', '37010103', 'E875', 3, 3, 2488, '37010000', '', '37'],
        ], 'death_oct.xlsx');
        $this->post('/manage/death-data/import', ['file' => $oct])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['message' => 'นำเข้าข้อมูลการตายเรียบร้อยแล้วทั้งหมด 2 รายการ (เพิ่มใหม่ 1, อัปเดต 1)']);

        // PID 2222222222222 (เดือน ม.ค.) ยังอยู่ครบ, PID 1111111111111 อัปเดตเป็น C719, PID 3333333333333 ไม่ซ้ำและใช้ค่าล่าสุด E875
        $this->assertSame(3, Death::count());
        $this->assertSame('I10', Death::where('pid', '2222222222222')->value('ncause'));
        $this->assertSame('C719', Death::where('pid', '1111111111111')->value('ncause'));
        $this->assertSame('E875', Death::where('pid', '3333333333333')->value('ncause'));
    }
}
