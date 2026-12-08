<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STEPS = ['register', 'wait_screen', 'screen', 'wait_doctor', 'doctor', 'rx', 'lab', 'xray', 'total'];

    /**
     * ระยะเวลารอคอย OPD แยกห้องตรวจ และการจับคู่ห้องตรวจกับคลินิก (ตรงกับ docs/extracted_schemas.json)
     */
    public function up(): void
    {
        if (!Schema::hasTable('clinic_group')) {
            Schema::create('clinic_group', function (Blueprint $table) {
                $table->string('clinic_code', 10)->primary();
                $table->string('clinic_name', 100);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!DB::table('clinic_group')->exists()) {
            foreach (['GOPD' => 'General OPD', 'NCD' => 'NCDs', 'SPEC' => 'Specialty Clinic'] as $code => $name) {
                DB::table('clinic_group')->insert([
                    'clinic_code' => $code,
                    'clinic_name' => $name,
                    'sort_order' => DB::table('clinic_group')->count() + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (!Schema::hasTable('clinic_department')) {
            Schema::create('clinic_department', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('depcode', 20);
                $table->string('depname')->nullable();
                $table->string('clinic_code', 10)->nullable();
                $table->timestamps();
                $table->primary(['hospcode', 'depcode']);
            });
        }

        foreach (['opd_waiting_dep' => false, 'opd_waiting_dep_hour' => true] as $name => $hourly) {
            if (Schema::hasTable($name)) {
                continue;
            }
            Schema::create($name, function (Blueprint $table) use ($hourly) {
                $table->string('hospcode', 10);
                $table->date('vstdate');
                if ($hourly) {
                    $table->unsignedTinyInteger('visit_hour');
                }
                $table->string('depcode', 20);
                $table->unsignedInteger('visit_total')->default(0);

                foreach (self::STEPS as $step) {
                    $table->decimal("{$step}_sum", 14, 2)->default(0);
                    $table->unsignedInteger("{$step}_cnt")->default(0);
                }

                $table->timestamps();
                $table->primary($hourly ? ['hospcode', 'vstdate', 'visit_hour', 'depcode'] : ['hospcode', 'vstdate', 'depcode']);
                $table->index('vstdate');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opd_waiting_dep_hour');
        Schema::dropIfExists('opd_waiting_dep');
        Schema::dropIfExists('clinic_department');
        Schema::dropIfExists('clinic_group');
    }
};
