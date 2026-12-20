<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UserDoctorSearchTest extends TestCase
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

        Schema::create('hospitals', function (Blueprint $table) {
            $table->id();
            $table->string('hospcode', 10)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->string('hospcode', 10)->nullable();
            $table->string('position')->nullable();
            $table->string('cid', 13)->nullable();
            $table->string('active', 1)->default('Y');
            $table->tinyInteger('allow_death')->default(0);
            $table->tinyInteger('allow_death_dashboard')->default(0);
            $table->tinyInteger('allow_birth')->default(0);
            $table->tinyInteger('allow_birth_dashboard')->default(0);
            $table->tinyInteger('allow_aemr')->default(0);
            $table->tinyInteger('allow_opoh')->default(0);
            $table->tinyInteger('allow_opoh_doctor')->default(0);
            $table->tinyInteger('allow_opoh_drug')->default(0);
            $table->timestamps();
        });

        Schema::create('master_doctor', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->string('code', 20);
            $table->string('name')->nullable();
            $table->string('pname', 50)->nullable();
            $table->string('fname', 100)->nullable();
            $table->string('lname', 100)->nullable();
            $table->string('cid', 20)->nullable();
            $table->string('licenseno', 50)->nullable();
            $table->string('spclty', 20)->nullable();
            $table->string('position_id', 20)->nullable();
            $table->string('position_name', 150)->nullable();
            $table->string('provider_type_code', 20)->nullable();
            $table->string('is_active', 1)->default('Y');
            $table->timestamps();
        });

        DB::table('hospitals')->insert([
            ['hospcode' => '10989', 'name' => 'รพ.หัวตะพาน', 'is_active' => true],
            ['hospcode' => '10703', 'name' => 'รพ.อำนาจเจริญ', 'is_active' => true],
        ]);

        DB::table('users')->insert([
            'name' => 'นพ.สมชาย ใจดี',
            'email' => 'somchai@example.com',
            'password' => 'secret',
            'role' => 'user',
            'cid' => '1100100123456',
        ]);

        DB::table('master_doctor')->insert([
            [
                'hospcode' => '10989', 'code' => '001', 'name' => 'นพ.สมชาย ใจดี',
                'pname' => 'นพ.', 'fname' => 'สมชาย', 'lname' => 'ใจดี',
                'cid' => '1100100123456', 'licenseno' => 'ว.12345',
                'position_name' => 'นายแพทย์ชำนาญการ', 'is_active' => 'Y',
            ],
            [
                'hospcode' => '10703', 'code' => '002', 'name' => '',
                'pname' => 'พญ.', 'fname' => 'สมหญิง', 'lname' => 'รักดี',
                'cid' => '1100100999999', 'licenseno' => 'ว.99999',
                'position_name' => 'นายแพทย์ปฏิบัติการ', 'is_active' => 'Y',
            ],
        ]);
    }

    private function actingAsRole(string $role): void
    {
        $user = new User();
        $user->forceFill(['id' => 99, 'role' => $role]);
        $this->actingAs($user, 'web');
    }

    public function test_admin_can_search_doctors_by_name_cid_and_hospital(): void
    {
        $this->actingAsRole('admin');

        $res = $this->getJson('/manage/users/search-doctors?q=สม')->assertOk();
        $res->assertJsonPath('table_ready', true);
        $this->assertCount(2, $res->json('data'));

        // จับคู่ has_user จาก cid และ fallback name จาก pname+fname+lname
        $byCid = collect($res->json('data'))->keyBy('cid');
        $this->assertTrue($byCid['1100100123456']['has_user']);
        $this->assertFalse($byCid['1100100999999']['has_user']);
        $this->assertSame('พญ.สมหญิง รักดี', $byCid['1100100999999']['name']);

        // กรองด้วย hospcode และเลข ว.
        $filtered = $this->getJson('/manage/users/search-doctors?q=99999&hospcode=10703')->assertOk();
        $this->assertCount(1, $filtered->json('data'));
        $this->assertSame('10703', $filtered->json('data.0.hospcode'));
    }

    public function test_non_admin_cannot_search_doctors(): void
    {
        $this->actingAsRole('user');
        $this->getJson('/manage/users/search-doctors?q=สม')->assertRedirect();
    }

    public function test_handles_missing_master_doctor_table_gracefully(): void
    {
        Schema::drop('master_doctor');
        $this->actingAsRole('admin');

        $this->getJson('/manage/users/search-doctors?q=สม')
            ->assertOk()
            ->assertJsonPath('table_ready', false)
            ->assertJsonPath('data', []);
    }

    public function test_create_user_with_cid_allows_blank_email_and_password_for_provider_id(): void
    {
        $this->actingAsRole('admin');

        $this->postJson('/manage/users', [
            'name' => 'พญ.สมหญิง รักดี',
            'position' => 'นายแพทย์ปฏิบัติการ',
            'hospcode' => '10703',
            'cid' => '1100100999999',
            'email' => '',
            'password' => '',
            'role' => 'user',
            'active' => 'Y',
        ])->assertOk()->assertJsonPath('success', true);

        $created = User::where('cid', '1100100999999')->first();
        $this->assertNotNull($created);
        $this->assertSame('1100100999999@aopod.local', $created->email);
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('12345678', $created->password));

        // ไม่มี CID และไม่กรอกอีเมล/รหัสผ่าน ต้องถูกปฏิเสธ (422)
        $this->postJson('/manage/users', [
            'name' => 'ผู้ใช้ไม่มีบัตร',
            'role' => 'user',
        ])->assertStatus(422)->assertJsonValidationErrors(['email', 'password']);
    }
}
