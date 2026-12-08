<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['opd_waiting_time', 'opd_waiting_hour', 'opd_waiting_dep', 'opd_waiting_dep_hour'];

    /**
     * จำนวนรายที่เวลารวมเกิน 2 ชั่วโมง (ตรงกับ docs/extracted_schemas.json)
     * เป็น null ได้ เพื่อแยกข้อมูลจาก agent รุ่นเก่าที่ไม่ได้ส่งค่านี้ออกจาก "ไม่มีรายที่เกิน"
     */
    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && !Schema::hasColumn($name, 'total_over2h')) {
                Schema::table($name, fn(Blueprint $table) => $table->unsignedInteger('total_over2h')->nullable()->after('total_cnt'));
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'total_over2h')) {
                Schema::table($name, fn(Blueprint $table) => $table->dropColumn('total_over2h'));
            }
        }
    }
};
