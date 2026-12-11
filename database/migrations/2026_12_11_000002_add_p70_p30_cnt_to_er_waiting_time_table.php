<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** จำนวนรายที่คิดเวลาได้แยกแต่ละช่วงของ 20-70-30 (ช่วง 70 และ 30 น.) */
    public function up(): void
    {
        if (!Schema::hasTable('er_waiting_time')) {
            return;
        }

        Schema::table('er_waiting_time', function (Blueprint $table) {
            foreach (['p70_cnt', 'p30_cnt'] as $column) {
                if (!Schema::hasColumn('er_waiting_time', $column)) {
                    $table->unsignedInteger($column)->nullable();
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
            $table->dropColumn(['p70_cnt', 'p30_cnt']);
        });
    }
};
