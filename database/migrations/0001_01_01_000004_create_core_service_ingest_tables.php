<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration Group: Core Hospital Services Ingest Tables (OPD, IPD, Refer, Operation, Bed, Waiting Time)
 */
return new class extends Migration
{
    private const OPD_WAITING_STEPS = ['register', 'wait_screen', 'screen', 'wait_doctor', 'doctor', 'rx', 'lab', 'xray', 'total'];
    private const ER_WAITING_STEPS = ['register', 'triage', 'wait_doctor', 'doctor', 'stay'];

    public function up(): void
    {
        Schema::create('opd', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->unsignedInteger('hn_total')->default(0);
            $table->unsignedInteger('visit_total')->default(0);
            $table->unsignedInteger('visit_total_op')->default(0);
            $table->unsignedInteger('visit_total_pp')->default(0);
            $table->integer('visit_endpoint');
            $table->unsignedInteger('visit_ucs_incup')->default(0);
            $table->unsignedInteger('visit_ucs_inprov')->default(0);
            $table->unsignedInteger('visit_ucs_outprov')->default(0);
            $table->unsignedInteger('visit_ofc')->default(0);
            $table->unsignedInteger('visit_bkk')->default(0);
            $table->unsignedInteger('visit_bmt')->default(0);
            $table->unsignedInteger('visit_sss')->default(0);
            $table->unsignedInteger('visit_lgo')->default(0);
            $table->unsignedInteger('visit_fss')->default(0);
            $table->unsignedInteger('visit_stp')->default(0);
            $table->unsignedInteger('visit_pay')->default(0);
            $table->integer('visit_ucs_healthmed');
            $table->integer('visit_healthmed');
            $table->integer('visit_dent');
            $table->integer('visit_physic');
            $table->integer('visit_anc')->nullable();
            $table->integer('visit_telehealth')->nullable();
            $table->integer('visit_moph_oapp_booking')->nullable();
            $table->integer('visit_moph_oapp')->nullable();
            $table->double('inc_total', 15, 2);
            $table->double('inc_lab_total', 15, 2);
            $table->double('inc_drug_total', 15, 2);
            $table->double('inc_ucs_incup', 15, 2);
            $table->double('inc_lab_ucs_incup', 15, 2);
            $table->double('inc_drug_ucs_incup', 15, 2);
            $table->double('inc_ucs_inprov', 15, 2);
            $table->double('inc_lab_ucs_inprov', 15, 2);
            $table->double('inc_drug_ucs_inprov', 15, 2);
            $table->double('inc_ucs_outprov', 15, 2);
            $table->double('inc_lab_ucs_outprov', 15, 2);
            $table->double('inc_drug_ucs_outprov', 15, 2);
            $table->double('inc_ofc', 15, 2);
            $table->double('inc_lab_ofc', 15, 2);
            $table->double('inc_drug_ofc', 15, 2);
            $table->double('inc_bkk', 15, 2);
            $table->double('inc_lab_bkk', 15, 2);
            $table->double('inc_drug_bkk', 15, 2);
            $table->double('inc_bmt', 15, 2);
            $table->double('inc_lab_bmt', 15, 2);
            $table->double('inc_drug_bmt', 15, 2);
            $table->double('inc_sss', 15, 2);
            $table->double('inc_lab_sss', 15, 2);
            $table->double('inc_drug_sss', 15, 2);
            $table->double('inc_lgo', 15, 2);
            $table->double('inc_lab_lgo', 15, 2);
            $table->double('inc_drug_lgo', 15, 2);
            $table->double('inc_fss', 15, 2);
            $table->double('inc_lab_fss', 15, 2);
            $table->double('inc_drug_fss', 15, 2);
            $table->double('inc_stp', 15, 2);
            $table->double('inc_lab_stp', 15, 2);
            $table->double('inc_drug_stp', 15, 2);
            $table->double('inc_pay', 15, 2);
            $table->double('inc_lab_pay', 15, 2);
            $table->double('inc_drug_pay', 15, 2);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['hospcode', 'vstdate']);
            $table->index(['vstdate'], 'opd_vstdate_index');
        });

        Schema::create('ipd', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('dchdate');
            $table->integer('an_total');
            $table->unsignedInteger('admdate')->default(0);
            $table->unsignedDouble('bed_occupancy', 10, 2)->default(0.00);
            $table->unsignedDouble('active_bed', 10, 2)->default(0.00);
            $table->unsignedDouble('cmi', 10, 2)->default(0.00);
            $table->double('adjrw', 10, 5);
            $table->double('inc_total', 15, 2);
            $table->double('inc_lab_total', 15, 2);
            $table->double('inc_drug_total', 15, 2);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['hospcode', 'dchdate']);
            $table->index(['dchdate'], 'ipd_dchdate_index');
        });

        Schema::create('refer', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->unsignedInteger('visit_referout_inprov')->default(0);
            $table->unsignedInteger('visit_referout_outprov')->default(0);
            $table->unsignedInteger('visit_referout_inprov_ipd')->default(0);
            $table->unsignedInteger('visit_referout_outprov_ipd')->default(0);
            $table->unsignedInteger('visit_referin_inprov')->default(0);
            $table->unsignedInteger('visit_referin_outprov')->default(0);
            $table->unsignedInteger('visit_referin_inprov_ipd')->default(0);
            $table->unsignedInteger('visit_referin_outprov_ipd')->default(0);
            $table->unsignedInteger('visit_referback_inprov')->default(0);
            $table->unsignedInteger('visit_referback_outprov')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['hospcode', 'vstdate']);
            $table->index(['vstdate'], 'refer_vstdate_index');
        });

        Schema::create('operation', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->unsignedInteger('visit_operation')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['hospcode', 'vstdate']);
            $table->index(['vstdate'], 'operation_vstdate_index');
        });

        Schema::create('ipd_bed_dep', function (Blueprint $table) {
            $table->string('hospcode', 9);
            $table->string('bed_code', 6);
            $table->integer('bed_qty')->nullable();
            $table->integer('bed_use')->nullable();
            $table->timestamp('updated_at')->nullable()->useCurrent();
            $table->primary(['hospcode', 'bed_code']);
        });

        Schema::create('opd_waiting_time', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->string('dept_type', 3);
            $table->unsignedInteger('visit_total')->default(0);
            foreach (self::OPD_WAITING_STEPS as $step) {
                $table->decimal("{$step}_sum", 14, 2)->default(0);
                $table->unsignedInteger("{$step}_cnt")->default(0);
            }
            $table->unsignedInteger('total_over2h')->nullable();
            $table->timestamps();
            $table->primary(['hospcode', 'vstdate', 'dept_type']);
            $table->index('vstdate');
        });

        Schema::create('opd_waiting_hour', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->unsignedTinyInteger('visit_hour');
            $table->string('dept_type', 3);
            $table->unsignedInteger('visit_total')->default(0);
            foreach (self::OPD_WAITING_STEPS as $step) {
                $table->decimal("{$step}_sum", 14, 2)->default(0);
                $table->unsignedInteger("{$step}_cnt")->default(0);
            }
            $table->unsignedInteger('total_over2h')->nullable();
            $table->timestamps();
            $table->primary(['hospcode', 'vstdate', 'visit_hour', 'dept_type']);
            $table->index('vstdate');
        });

        Schema::create('opd_waiting_dep', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->string('depcode', 20);
            $table->unsignedInteger('visit_total')->default(0);
            foreach (self::OPD_WAITING_STEPS as $step) {
                $table->decimal("{$step}_sum", 14, 2)->default(0);
                $table->unsignedInteger("{$step}_cnt")->default(0);
            }
            $table->unsignedInteger('total_over2h')->nullable();
            $table->timestamps();
            $table->primary(['hospcode', 'vstdate', 'depcode']);
            $table->index('vstdate');
        });

        Schema::create('opd_waiting_dep_hour', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->unsignedTinyInteger('visit_hour');
            $table->string('depcode', 20);
            $table->unsignedInteger('visit_total')->default(0);
            foreach (self::OPD_WAITING_STEPS as $step) {
                $table->decimal("{$step}_sum", 14, 2)->default(0);
                $table->unsignedInteger("{$step}_cnt")->default(0);
            }
            $table->unsignedInteger('total_over2h')->nullable();
            $table->timestamps();
            $table->primary(['hospcode', 'vstdate', 'visit_hour', 'depcode']);
            $table->index('vstdate');
        });

        Schema::create('er_waiting_time', function (Blueprint $table) {
            $table->string('hospcode', 10);
            $table->date('vstdate');
            $table->unsignedTinyInteger('er_level');
            $table->unsignedInteger('visit_total')->default(0);
            foreach (self::ER_WAITING_STEPS as $step) {
                $table->decimal("{$step}_sum", 14, 2)->default(0);
                $table->unsignedInteger("{$step}_cnt")->default(0);
            }
            $table->decimal('stay_max', 14, 2)->default(0);
            $table->unsignedInteger('triage_ok_cnt')->nullable();
            $table->unsignedInteger('doctor_ok_cnt')->nullable();
            $table->unsignedInteger('stay_ok_cnt')->nullable();
            $table->unsignedInteger('p203_cnt')->nullable();
            $table->unsignedInteger('p20_ok_cnt')->nullable();
            $table->unsignedInteger('p70_ok_cnt')->nullable();
            $table->unsignedInteger('p30_ok_cnt')->nullable();
            $table->unsignedInteger('p120_ok_cnt')->nullable();
            $table->decimal('p20_sum', 14, 2)->nullable();
            $table->decimal('p70_sum', 14, 2)->nullable();
            $table->decimal('p30_sum', 14, 2)->nullable();
            $table->unsignedInteger('p70_cnt')->nullable();
            $table->unsignedInteger('p30_cnt')->nullable();
            $table->timestamps();
            $table->primary(['hospcode', 'vstdate', 'er_level']);
            $table->index('vstdate');
        });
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
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_ipd');
        Schema::dropIfExists('claim_opd');
        Schema::dropIfExists('er_waiting_time');
        Schema::dropIfExists('opd_waiting_dep_hour');
        Schema::dropIfExists('opd_waiting_dep');
        Schema::dropIfExists('opd_waiting_hour');
        Schema::dropIfExists('opd_waiting_time');
        Schema::dropIfExists('ipd_bed_dep');
        Schema::dropIfExists('operation');
        Schema::dropIfExists('refer');
        Schema::dropIfExists('ipd');
        Schema::dropIfExists('opd');
    }
};
