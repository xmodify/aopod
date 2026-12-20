<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('master_drugitems')) {
            Schema::table('master_drugitems', function (Blueprint $table) {
                if (!Schema::hasColumn('master_drugitems', 'gpu_code')) {
                    $table->string('gpu_code', 20)->nullable()->after('tmtid');
                    $table->index('gpu_code', 'idx_master_drug_gpu');
                }
                if (!Schema::hasColumn('master_drugitems', 'gpu_name')) {
                    $table->string('gpu_name', 255)->nullable()->after('gpu_code');
                }
            });
        }

        if (Schema::hasTable('opoh_drugs')) {
            Schema::table('opoh_drugs', function (Blueprint $table) {
                if (!Schema::hasColumn('opoh_drugs', 'gpu_code')) {
                    $table->string('gpu_code', 20)->nullable()->after('drug_name');
                    $table->index('gpu_code', 'idx_opoh_drugs_gpu');
                }
                if (!Schema::hasColumn('opoh_drugs', 'gpu_name')) {
                    $table->string('gpu_name', 255)->nullable()->after('gpu_code');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('master_drugitems')) {
            Schema::table('master_drugitems', function (Blueprint $table) {
                if (Schema::hasColumn('master_drugitems', 'gpu_name')) {
                    $table->dropColumn('gpu_name');
                }
                if (Schema::hasColumn('master_drugitems', 'gpu_code')) {
                    $table->dropIndex('idx_master_drug_gpu');
                    $table->dropColumn('gpu_code');
                }
            });
        }

        if (Schema::hasTable('opoh_drugs')) {
            Schema::table('opoh_drugs', function (Blueprint $table) {
                if (Schema::hasColumn('opoh_drugs', 'gpu_name')) {
                    $table->dropColumn('gpu_name');
                }
                if (Schema::hasColumn('opoh_drugs', 'gpu_code')) {
                    $table->dropIndex('idx_opoh_drugs_gpu');
                    $table->dropColumn('gpu_code');
                }
            });
        }
    }
};
