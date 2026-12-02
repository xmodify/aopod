<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STEPS = ['register', 'triage', 'wait_doctor', 'doctor', 'stay'];

    /**
     * ระยะเวลา ER แยกตามความรุนแรง er_regist.er_emergency_type (ตรงกับ docs/extracted_schemas.json)
     * er_level 1-5 = Resuscitate .. Non Urgency, 0 = ไม่ระบุ
     * เก็บผลรวมนาที (*_sum) และจำนวนราย (*_cnt) เพื่อให้รวมเป็นเดือน/ปีได้ถูกต้อง
     */
    public function up(): void
    {
        if (Schema::hasTable('er_waiting_time')) {
            return;
        }

        Schema::create('er_waiting_time', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->unsignedTinyInteger('er_level');
            $table->unsignedInteger('visit_total')->default(0);

            foreach (self::STEPS as $step) {
                $table->decimal("{$step}_sum", 14, 2)->default(0);
                $table->unsignedInteger("{$step}_cnt")->default(0);
            }
            $table->decimal('stay_max', 14, 2)->default(0);

            $table->timestamps();
            $table->primary(['hospcode', 'vstdate', 'er_level']);
            $table->index('vstdate');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('er_waiting_time');
    }
};
