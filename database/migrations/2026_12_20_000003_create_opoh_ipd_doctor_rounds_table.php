<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('opoh_ipd_doctor_rounds')) {
            Schema::create('opoh_ipd_doctor_rounds', function (Blueprint $table) {
                $table->id();
                $table->string('hospcode', 10);
                $table->date('round_date');
                $table->string('spclty_code', 10);
                $table->unsignedBigInteger('doctor_id')->nullable();
                $table->string('licenseno', 20)->nullable();
                $table->string('specialty_name', 100);
                // จำนวนครั้งที่แพทย์ขึ้นตรวจผู้ป่วยในวันนั้น (1 AN ต่อ 1 วัน ต่อ 1 แพทย์ = 1 ครั้ง)
                $table->unsignedInteger('round_total')->default(0);
                // จำนวนใบ Order Sheet ที่แพทย์สั่งในวันนั้น
                $table->unsignedInteger('order_sheet_total')->default(0);
                // จำนวนใบ Order Sheet ที่มีบันทึก SOAP (pn_s/o/a/p/note)
                $table->unsignedInteger('soap_total')->default(0);
                $table->timestamps();

                $table->unique(['hospcode', 'round_date', 'spclty_code', 'doctor_id'], 'uk_opoh_ipd_rounds');
                $table->index(['round_date'], 'idx_ipd_rounds_date');
                $table->index(['hospcode'], 'idx_ipd_rounds_hosp');
                $table->index(['doctor_id', 'licenseno'], 'idx_ipd_rounds_doc');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opoh_ipd_doctor_rounds');
    }
};
