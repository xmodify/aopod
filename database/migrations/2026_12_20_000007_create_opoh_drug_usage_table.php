<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('opoh_drug_usage')) {
            Schema::create('opoh_drug_usage', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('hospcode', 10);
                $table->date('rxdate');
                $table->string('drug_code', 20);
                $table->string('service_type', 5);         // OPD | IPD
                $table->string('pttype_group', 20);        // ucs_incup | ucs_outprov | ofc | lgo | sss | other
                $table->char('is_opoh_doctor', 1)->default('N'); // Y = แพทย์ OPOH สั่ง, N = แพทย์ รพ. สั่ง
                $table->unsignedInteger('case_count')->default(0);
                $table->unsignedInteger('rx_count')->default(0);
                $table->decimal('qty', 14, 2)->default(0);
                $table->decimal('sum_price', 14, 2)->default(0);
                $table->decimal('sum_cost', 14, 2)->default(0);
                $table->timestamps();

                $table->unique(
                    ['hospcode', 'rxdate', 'drug_code', 'service_type', 'pttype_group', 'is_opoh_doctor'],
                    'uq_opoh_drug_usage'
                );
                $table->index(['rxdate', 'hospcode'], 'idx_odu_date_hosp');
                $table->index(['drug_code', 'rxdate'], 'idx_odu_drug_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opoh_drug_usage');
    }
};
