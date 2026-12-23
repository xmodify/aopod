<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration Group: Lookup & Master Reference Tables
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ipd_bed_type')) {
            Schema::create('ipd_bed_type', function (Blueprint $table) {
                $table->string('bed_code', 6);
                $table->string('bed_name', 100);
                $table->string('unit', 100);
                $table->primary(['bed_code']);
            });
        }

        if (!Schema::hasTable('opoh_doctors')) {
            Schema::create('opoh_doctors', function (Blueprint $table) {
                $table->id();
                $table->string('pname', 50)->nullable();
                $table->string('fname', 100);
                $table->string('lname', 100);
                $table->string('doctor_name', 150);
                $table->string('cid', 13)->nullable();
                $table->string('licenseno', 20)->nullable();
                $table->string('spclty_code', 10);
                $table->string('specialty_name', 100);
                $table->string('position', 150)->nullable();
                $table->string('origin_hospcode', 10)->nullable();
                $table->enum('is_active', ['y','n'])->default('Y');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
                $table->index(['cid', 'licenseno', 'is_active'], 'idx_doctor_lookup');
                $table->index(['origin_hospcode'], 'idx_doctor_origin');
            });
        }

        if (!Schema::hasTable('opoh_drugs')) {
            Schema::create('opoh_drugs', function (Blueprint $table) {
                $table->string('drug_code', 20)->primary();
                $table->string('drug_name', 255);
                $table->string('gpu_code', 20)->nullable();
                $table->string('gpu_name', 255)->nullable();
                $table->string('spclty_code', 10)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->index(['gpu_code'], 'idx_opoh_drugs_gpu');
                $table->index(['spclty_code'], 'idx_opoh_drugs_spclty');
                $table->index(['is_active', 'sort_order'], 'idx_opoh_drugs_active');
            });
        }

        if (!Schema::hasTable('clinic_group')) {
            Schema::create('clinic_group', function (Blueprint $table) {
                $table->string('clinic_code', 10)->primary();
                $table->string('clinic_name', 100);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('opoh_specialties')) {
            Schema::create('opoh_specialties', function (Blueprint $table) {
                $table->string('spclty_code', 10)->primary();
                $table->string('name', 100);
                $table->string('color', 20)->default('#0d6efd');
                $table->string('icon', 50)->default('fa-user-doctor');
                $table->boolean('is_surgical')->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('master_department')) {
            Schema::create('master_department', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('depcode', 20);
                $table->string('depname', 255)->nullable();
                $table->string('spclty', 10)->nullable();
                $table->string('provis_code', 10)->nullable();
                $table->string('clinic_code', 10)->nullable();
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'depcode']);
                $table->index(['hospcode', 'is_active'], 'idx_master_dept_active');
                $table->index(['hospcode', 'clinic_code'], 'idx_master_dept_clinic');
            });
        }

        if (!Schema::hasTable('master_drugitems')) {
            Schema::create('master_drugitems', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('icode', 25);
                $table->string('name', 255)->nullable();
                $table->string('genericname', 255)->nullable();
                $table->string('dosageform', 100)->nullable();
                $table->string('strength', 150)->nullable();
                $table->string('units', 60)->nullable();
                $table->string('packsize', 50)->nullable();
                $table->decimal('unitprice', 14, 2)->nullable();
                $table->decimal('unitcost', 14, 2)->nullable();
                $table->string('income', 10)->nullable();
                $table->string('tmtid', 50)->nullable();
                $table->string('gpu_code', 20)->nullable();
                $table->string('gpu_name', 255)->nullable();
                $table->string('did', 30)->nullable();
                $table->string('ised', 20)->nullable();
                $table->string('provis_unit_code', 20)->nullable();
                $table->string('sks_drug_code', 50)->nullable();
                $table->string('opoh_drug_code', 30)->nullable();
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'icode']);
                $table->index(['hospcode', 'is_active'], 'idx_master_drug_active');
                $table->index(['tmtid'], 'idx_master_drug_tmtid');
                $table->index(['gpu_code'], 'idx_master_drug_gpu');
                $table->index(['did'], 'idx_master_drug_did');
                $table->index(['opoh_drug_code'], 'idx_master_drug_opoh');
            });
        }

        if (!Schema::hasTable('master_labitems')) {
            Schema::create('master_labitems', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('item_type', 10)->default('ITEM');
                $table->string('lccode', 30);
                $table->string('icode', 25)->nullable();
                $table->string('name', 255)->nullable();
                $table->string('unit', 60)->nullable();
                $table->decimal('unitprice', 14, 2)->nullable();
                $table->string('lab_group_code', 20)->nullable();
                $table->string('lab_group_name', 150)->nullable();
                $table->string('specimen', 100)->nullable();
                $table->char('panel', 1)->default('N');
                $table->string('tmlt', 30)->nullable();
                $table->string('loinc', 30)->nullable();
                $table->string('cscode', 30)->nullable();
                $table->string('provis_labcode', 30)->nullable();
                $table->string('billgroup', 20)->nullable();
                $table->string('std_lab_group', 30)->nullable();
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'item_type', 'lccode']);
                $table->index(['hospcode', 'is_active'], 'idx_master_lab_active');
                $table->index(['tmlt'], 'idx_master_lab_tmlt');
                $table->index(['loinc'], 'idx_master_lab_loinc');
                $table->index(['provis_labcode'], 'idx_master_lab_provis');
                $table->index(['std_lab_group'], 'idx_master_lab_stdgrp');
            });
        }

        if (!Schema::hasTable('master_pttype')) {
            Schema::create('master_pttype', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('pttype', 10);
                $table->string('name', 255)->nullable();
                $table->string('pcode', 10)->nullable();
                $table->string('hipdata_code', 20)->nullable();
                $table->string('nhso_code', 20)->nullable();
                $table->string('pttype_std_code', 20)->nullable();
                $table->string('provis_code', 20)->nullable();
                $table->string('paidst', 10)->nullable();
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'pttype']);
                $table->index(['hospcode', 'is_active'], 'idx_master_pttype_active');
                $table->index(['hipdata_code'], 'idx_master_pttype_hipdata');
                $table->index(['pttype_std_code'], 'idx_master_pttype_std');
            });
        }

        if (!Schema::hasTable('master_doctor')) {
            Schema::create('master_doctor', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('code', 20);
                $table->string('name', 255)->nullable();
                $table->string('pname', 50)->nullable();
                $table->string('fname', 100)->nullable();
                $table->string('lname', 100)->nullable();
                $table->string('cid', 20)->nullable();
                $table->string('licenseno', 50)->nullable();
                $table->string('spclty', 10)->nullable();
                $table->string('position_id', 20)->nullable();
                $table->string('position_name', 150)->nullable();
                $table->string('provider_type_code', 20)->nullable();
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'code']);
                $table->index(['hospcode', 'is_active'], 'idx_master_doc_active');
                $table->index(['cid'], 'idx_master_doc_cid');
                $table->index(['licenseno'], 'idx_master_doc_license');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('master_doctor');
        Schema::dropIfExists('master_pttype');
        Schema::dropIfExists('master_labitems');
        Schema::dropIfExists('master_drugitems');
        Schema::dropIfExists('master_department');
        Schema::dropIfExists('opoh_specialties');
        Schema::dropIfExists('clinic_group');
        Schema::dropIfExists('opoh_drugs');
        Schema::dropIfExists('opoh_doctors');
        Schema::dropIfExists('ipd_bed_type');
    }
};
