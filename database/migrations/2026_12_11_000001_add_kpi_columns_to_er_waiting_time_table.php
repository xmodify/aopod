<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COUNTS = [
        'triage_ok_cnt', 'doctor_ok_cnt', 'stay_ok_cnt',
        'p203_cnt', 'p20_ok_cnt', 'p70_ok_cnt', 'p30_ok_cnt', 'p120_ok_cnt',
    ];

    private const SUMS = ['p20_sum', 'p70_sum', 'p30_sum'];

    /**
     * ตัวชี้วัด ER ตามเกณฑ์กระทรวง: จำนวนรายที่ทันเกณฑ์ และแนวคิด 20-70-30
     * เป็น nullable เพื่อแยก "agent รุ่นเก่ายังไม่ส่ง" (null) ออกจาก "ส่งมาแล้วได้ 0 ราย"
     */
    public function up(): void
    {
        if (!Schema::hasTable('er_waiting_time')) {
            return;
        }

        Schema::table('er_waiting_time', function (Blueprint $table) {
            foreach (self::COUNTS as $column) {
                if (!Schema::hasColumn('er_waiting_time', $column)) {
                    $table->unsignedInteger($column)->nullable();
                }
            }
            foreach (self::SUMS as $column) {
                if (!Schema::hasColumn('er_waiting_time', $column)) {
                    $table->decimal($column, 14, 2)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('er_waiting_time')) {
            return;
        }

        Schema::table('er_waiting_time', function (Blueprint $table) {
            $table->dropColumn(array_merge(self::COUNTS, self::SUMS));
        });
    }
};
