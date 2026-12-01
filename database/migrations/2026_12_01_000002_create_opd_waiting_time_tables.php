<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STEPS = ['register', 'wait_screen', 'screen', 'wait_doctor', 'doctor', 'rx', 'lab', 'xray', 'total'];

    /**
     * ระยะเวลารอคอย OPD/ER (ตรงกับ docs/extracted_schemas.json)
     * เก็บผลรวมนาที (*_sum) และจำนวนราย (*_cnt) เพื่อให้รวมเป็นเดือน/ปีได้ถูกต้อง
     */
    public function up(): void
    {
        if (!Schema::hasTable('opd_waiting_time')) {
            Schema::create('opd_waiting_time', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->date('vstdate');
                $table->string('dept_type', 3);
                $table->unsignedInteger('visit_total')->default(0);

                foreach (self::STEPS as $step) {
                    $table->decimal("{$step}_sum", 14, 2)->default(0);
                    $table->unsignedInteger("{$step}_cnt")->default(0);
                }

                $table->timestamps();
                $table->primary(['hospcode', 'vstdate', 'dept_type']);
                $table->index('vstdate');
            });
        }

        if (!Schema::hasTable('opd_waiting_hour')) {
            Schema::create('opd_waiting_hour', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->date('vstdate');
                $table->unsignedTinyInteger('visit_hour');
                $table->string('dept_type', 3);
                $table->unsignedInteger('visit_total')->default(0);

                foreach (self::STEPS as $step) {
                    $table->decimal("{$step}_sum", 14, 2)->default(0);
                    $table->unsignedInteger("{$step}_cnt")->default(0);
                }

                $table->timestamps();
                $table->primary(['hospcode', 'vstdate', 'visit_hour', 'dept_type']);
                $table->index('vstdate');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opd_waiting_hour');
        Schema::dropIfExists('opd_waiting_time');
    }
};
