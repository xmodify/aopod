<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. master_department (ห้องตรวจ — ย้ายจาก clinic_department โดยคงค่า clinic_code ที่จับคู่ไว้เดิม)
        if (!Schema::hasTable('master_department')) {
            Schema::create('master_department', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('depcode', 20);
                $table->string('depname', 255)->nullable();
                $table->string('spclty', 10)->nullable();
                $table->string('provis_code', 10)->nullable(); // รหัสคลินิก 5 หลัก 43/16 แฟ้ม
                $table->string('clinic_code', 10)->nullable(); // จับคู่คลินิกกลางจังหวัด
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'depcode']);
                $table->index(['hospcode', 'is_active'], 'idx_master_dept_active');
                $table->index(['hospcode', 'clinic_code'], 'idx_master_dept_clinic');
            });

            if (Schema::hasTable('clinic_department')) {
                $oldRows = DB::table('clinic_department')->get();
                $batch = [];
                foreach ($oldRows as $r) {
                    $batch[] = [
                        'hospcode'    => $r->hospcode,
                        'depcode'     => $r->depcode,
                        'depname'     => $r->depname,
                        'spclty'      => null,
                        'provis_code' => null,
                        'clinic_code' => $r->clinic_code,
                        'is_active'   => 'Y',
                        'created_at'  => $r->created_at ?? now(),
                        'updated_at'  => $r->updated_at ?? now(),
                    ];
                }
                foreach (array_chunk($batch, 500) as $chunk) {
                    DB::table('master_department')->insertOrIgnore($chunk);
                }
            }
        }

        // 2. master_drugitems (รายการยา — โครงสร้าง drugcat + มาตรฐาน 43/16 แฟ้ม + OPOH)
        if (!Schema::hasTable('master_drugitems')) {
            Schema::create('master_drugitems', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('icode', 25);                      // hospdrugcode ใน HOSxP
                $table->string('name', 255)->nullable();          // tradename / ชื่อยา
                $table->string('genericname', 255)->nullable();   // generic_name
                $table->string('dosageform', 100)->nullable();
                $table->string('strength', 150)->nullable();
                $table->string('units', 60)->nullable();
                $table->string('packsize', 50)->nullable();
                $table->decimal('unitprice', 14, 2)->nullable();
                $table->decimal('unitcost', 14, 2)->nullable();
                $table->string('income', 10)->nullable();
                $table->string('tmtid', 50)->nullable();          // TMT / TPU code
                $table->string('did', 30)->nullable();            // รหัสยา 24 หลัก (DIDSTD / NDC24)
                $table->string('ised', 20)->nullable();           // บัญชียาหลัก (ก/ข/ค/ง/จ / E / N)
                $table->string('provis_unit_code', 20)->nullable(); // หน่วยนับ 43 แฟ้ม
                $table->string('sks_drug_code', 50)->nullable();  // รหัสเบิกจ่าย สปสช./กรมบัญชีกลาง
                $table->string('opoh_drug_code', 30)->nullable(); // Mapping ยา OPOH (คงค่าเมื่อ upsert)
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'icode']);
                $table->index(['hospcode', 'is_active'], 'idx_master_drug_active');
                $table->index(['tmtid'], 'idx_master_drug_tmtid');
                $table->index(['did'], 'idx_master_drug_did');
                $table->index(['opoh_drug_code'], 'idx_master_drug_opoh');
            });
        }

        // 3. master_labitems (รายการ Lab และ Lab Profile — โครงสร้าง labcat + TMLT + 43/16 แฟ้ม)
        if (!Schema::hasTable('master_labitems')) {
            Schema::create('master_labitems', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('item_type', 10)->default('ITEM'); // 'ITEM' (lab_items) หรือ 'PROFILE' (lab_items_sub_group)
                $table->string('lccode', 30);                     // lab_items_code หรือ lab_items_sub_group_code
                $table->string('icode', 25)->nullable();          // เชื่อม nondrugitems.icode
                $table->string('name', 255)->nullable();
                $table->string('unit', 60)->nullable();
                $table->decimal('unitprice', 14, 2)->nullable();
                $table->string('lab_group_code', 20)->nullable();
                $table->string('lab_group_name', 150)->nullable();
                $table->string('specimen', 100)->nullable();
                $table->char('panel', 1)->default('N');           // 'Y' = Profile/Panel, 'N' = Single Item
                $table->string('tmlt', 30)->nullable();           // รหัส TMLT มาตรฐาน
                $table->string('loinc', 30)->nullable();          // รหัส LOINC
                $table->string('cscode', 30)->nullable();         // รหัสกรมบัญชีกลาง / billcode
                $table->string('provis_labcode', 30)->nullable(); // รหัส 43 แฟ้ม LABFU
                $table->string('billgroup', 20)->nullable();      // income / หมวดค่ารักษา
                $table->string('std_lab_group', 30)->nullable();  // Mapping กลุ่ม Lab กลาง (คงค่าเมื่อ upsert)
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

        // 4. master_pttype (สิทธิการรักษา — รองรับเทียบ 43/16 แฟ้ม และสิทธิการเบิก)
        if (!Schema::hasTable('master_pttype')) {
            Schema::create('master_pttype', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('pttype', 10);
                $table->string('name', 255)->nullable();
                $table->string('pcode', 10)->nullable();
                $table->string('hipdata_code', 20)->nullable();
                $table->string('nhso_code', 20)->nullable();
                $table->string('pttype_std_code', 20)->nullable(); // รหัสสิทธิมาตรฐาน 4 หลัก 43/16 แฟ้ม
                $table->string('provis_code', 20)->nullable();     // provis_instype
                $table->string('paidst', 10)->nullable();
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'pttype']);
                $table->index(['hospcode', 'is_active'], 'idx_master_pttype_active');
                $table->index(['hipdata_code'], 'idx_master_pttype_hipdata');
                $table->index(['pttype_std_code'], 'idx_master_pttype_std');
            });
        }

        // 5. master_doctor (แพทย์และผู้ให้บริการ — รองรับเทียบ 43/16 แฟ้ม PROVIDER และ OPOH)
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
                $table->string('provider_type_code', 20)->nullable(); // รหัสประเภทบุคลากร 43 แฟ้ม
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->primary(['hospcode', 'code']);
                $table->index(['hospcode', 'is_active'], 'idx_master_doc_active');
                $table->index(['cid'], 'idx_master_doc_cid');
                $table->index(['licenseno'], 'idx_master_doc_license');
            });
        }

        // 6. เพิ่มคอลัมน์รอบส่งข้อมูลพื้นฐาน (หมวดที่ 3: รายวัน) ใน agent_schedules
        if (Schema::hasTable('agent_schedules')) {
            Schema::table('agent_schedules', function (Blueprint $table) {
                if (!Schema::hasColumn('agent_schedules', 'master_sync_hour')) {
                    $table->unsignedTinyInteger('master_sync_hour')->default(2)->after('bed_interval_mins');
                }
                if (!Schema::hasColumn('agent_schedules', 'master_sync_minute')) {
                    $table->unsignedTinyInteger('master_sync_minute')->default(0)->after('master_sync_hour');
                }
                if (!Schema::hasColumn('agent_schedules', 'master_sync_active')) {
                    $table->boolean('master_sync_active')->default(true)->after('master_sync_minute');
                }
            });
        }

        // ลบตารางเก่า clinic_department หลังจากย้ายข้อมูลเข้า master_department แล้ว
        if (Schema::hasTable('clinic_department') && Schema::hasTable('master_department')) {
            Schema::dropIfExists('clinic_department');
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('clinic_department') && Schema::hasTable('master_department')) {
            Schema::create('clinic_department', function (Blueprint $table) {
                $table->string('hospcode', 10);
                $table->string('depcode', 20);
                $table->string('depname')->nullable();
                $table->string('clinic_code', 10)->nullable();
                $table->timestamps();
                $table->primary(['hospcode', 'depcode']);
            });

            $rows = DB::table('master_department')->get();
            foreach (array_chunk($rows->all(), 500) as $chunk) {
                DB::table('clinic_department')->insertOrIgnore(array_map(fn($r) => [
                    'hospcode'    => $r->hospcode,
                    'depcode'     => $r->depcode,
                    'depname'     => $r->depname,
                    'clinic_code' => $r->clinic_code,
                    'created_at'  => $r->created_at,
                    'updated_at'  => $r->updated_at,
                ], $chunk));
            }
        }

        Schema::dropIfExists('master_doctor');
        Schema::dropIfExists('master_pttype');
        Schema::dropIfExists('master_labitems');
        Schema::dropIfExists('master_drugitems');
        Schema::dropIfExists('master_department');

        if (Schema::hasTable('agent_schedules')) {
            Schema::table('agent_schedules', function (Blueprint $table) {
                $cols = array_filter(['master_sync_hour', 'master_sync_minute', 'master_sync_active'], fn($c) => Schema::hasColumn('agent_schedules', $c));
                if ($cols) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
