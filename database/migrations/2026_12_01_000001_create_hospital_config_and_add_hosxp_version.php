<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ให้ตาราง hospital_config ตรงกับ docs/extracted_schemas.json:
     * 1. สร้างตารางหากยังไม่มี (กรณีติดตั้งใหม่)
     * 2. เพิ่มคอลัมน์ hosxp_version (v3 / xe4) หากตารางมีอยู่แล้ว
     */
    public function up(): void
    {
        if (!Schema::hasTable('hospital_config')) {
            Schema::create('hospital_config', function (Blueprint $table) {
                $table->string('hospcode', 20)->primary();
                $table->string('hospname', 100)->nullable();
                $table->integer('bed_qty')->nullable()->default(0);
                $table->integer('bed_use')->nullable()->default(0);
                $table->integer('bed_report')->nullable();
                $table->string('hosxp_version', 10)->nullable();
                $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

                $table->unique('hospcode', 'hospcode');
            });

            return;
        }

        if (!Schema::hasColumn('hospital_config', 'hosxp_version')) {
            Schema::table('hospital_config', function (Blueprint $table) {
                $table->string('hosxp_version', 10)->nullable()->after('bed_report');
            });
        }
    }

    /**
     * ไม่ลบตาราง เพราะอาจมีอยู่ก่อน migration นี้และมีข้อมูลใช้งานจริง
     */
    public function down(): void
    {
        if (Schema::hasColumn('hospital_config', 'hosxp_version')) {
            Schema::table('hospital_config', function (Blueprint $table) {
                $table->dropColumn('hosxp_version');
            });
        }
    }
};
