<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * สร้างตาราง claim_opd / claim_ipd แยกสำหรับรับข้อมูลจาก H-RiMS
 * และลบคอลัมน์/ตารางเก่าที่ AOPOD-Agent ไม่ได้ส่งและหน้าเว็บไม่ได้ใช้งานแล้ว
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('claim_opd')) {
            Schema::create('claim_opd', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->date('vstdate');
                $table->string('claim_group', 30);
                $table->unsignedInteger('visit_total')->default(0);
                $table->unsignedInteger('visit_claim')->default(0);
                $table->decimal('inc_total', 15, 2)->default(0);
                $table->decimal('inc_claim', 15, 2)->default(0);
                $table->decimal('inc_receive', 15, 2)->default(0);
                $table->timestamps();

                $table->primary(['hospcode', 'vstdate', 'claim_group']);
                $table->index(['vstdate'], 'claim_opd_vstdate_index');
                $table->index(['claim_group'], 'claim_opd_group_index');
            });
        }

        if (!Schema::hasTable('claim_ipd')) {
            Schema::create('claim_ipd', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->date('dchdate');
                $table->string('claim_group', 30);
                $table->unsignedInteger('an_total')->default(0);
                $table->unsignedInteger('an_claim')->default(0);
                $table->decimal('adjrw_total', 12, 4)->default(0);
                $table->decimal('adjrw_claim', 12, 4)->default(0);
                $table->decimal('inc_total', 15, 2)->default(0);
                $table->decimal('inc_claim', 15, 2)->default(0);
                $table->decimal('inc_receive', 15, 2)->default(0);
                $table->timestamps();

                $table->primary(['hospcode', 'dchdate', 'claim_group']);
                $table->index(['dchdate'], 'claim_ipd_dchdate_index');
                $table->index(['claim_group'], 'claim_ipd_group_index');
            });
        }

        // ลบตาราง lookup_icd10 (ย้ายไปเก็บใน main_setting: agent_lookup_icd10_pp แล้ว)
        Schema::dropIfExists('lookup_icd10');

        // ลบคอลัมน์เก่าที่แยกตารางออกไปแล้ว (refer, operation, claim) ออกจาก opd
        $opdDropCols = array_values(array_filter([
            'visit_ppfs', 'visit_ppfs_claim',
            'visit_ucs_cr', 'visit_ucs_cr_claim',
            'visit_ucs_herb', 'visit_ucs_herb_claim',
            'visit_operation',
            'visit_referout_inprov', 'visit_referout_outprov',
            'visit_referout_inprov_ipd', 'visit_referout_outprov_ipd',
            'visit_referin_inprov', 'visit_referin_outprov',
            'visit_referin_inprov_ipd', 'visit_referin_outprov_ipd',
            'visit_referback_inprov', 'visit_referback_outprov',
            'inc_ppfs', 'inc_ppfs_claim', 'inc_ppfs_receive',
            'inc_uccr', 'inc_uccr_claim', 'inc_uccr_receive',
            'inc_herb', 'inc_herb_claim', 'inc_herb_receive',
        ], fn (string $c) => Schema::hasColumn('opd', $c)));

        if (!empty($opdDropCols)) {
            Schema::table('opd', function (Blueprint $table) use ($opdDropCols) {
                $table->dropColumn($opdDropCols);
            });
        }

        // ลบ bed_qty, bed_use ออกจาก hospital_config (ย้ายไปใช้ ipd_bed_dep แล้ว)
        $hcDropCols = array_values(array_filter(
            ['bed_qty', 'bed_use'],
            fn (string $c) => Schema::hasColumn('hospital_config', $c)
        ));
        if (!empty($hcDropCols)) {
            Schema::table('hospital_config', function (Blueprint $table) use ($hcDropCols) {
                $table->dropColumn($hcDropCols);
            });
        }

        // ลบคอลัมน์ตั้งเวลาเวอร์ชันเก่าออกจาก agent_schedules
        $schedDropCols = array_values(array_filter(
            ['schedule_type', 'interval_mins', 'daily_hour', 'daily_minute'],
            fn (string $c) => Schema::hasColumn('agent_schedules', $c)
        ));
        if (!empty($schedDropCols)) {
            Schema::table('agent_schedules', function (Blueprint $table) use ($schedDropCols) {
                $table->dropColumn($schedDropCols);
            });
        }

        // ลบคอลัมน์ที่ไม่ได้ใช้ใน budget_year
        $byDropCols = array_values(array_filter(
            ['ACTIVE', 'DAY_PER_YEAR'],
            fn (string $c) => Schema::hasColumn('budget_year', $c)
        ));
        if (!empty($byDropCols)) {
            Schema::table('budget_year', function (Blueprint $table) use ($byDropCols) {
                $table->dropColumn($byDropCols);
            });
        }

        // ลบคอลัมน์ contact ที่ไม่ได้ใช้ใน hospitals
        if (Schema::hasColumn('hospitals', 'contact')) {
            Schema::table('hospitals', function (Blueprint $table) {
                $table->dropColumn('contact');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_ipd');
        Schema::dropIfExists('claim_opd');
    }
};
