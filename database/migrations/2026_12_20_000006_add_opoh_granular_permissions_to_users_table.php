<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'allow_opoh_doctor')) {
                    $table->boolean('allow_opoh_doctor')->default(false)->after('allow_opoh');
                }
                if (!Schema::hasColumn('users', 'allow_opoh_drug')) {
                    $table->boolean('allow_opoh_drug')->default(false)->after('allow_opoh_doctor');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'allow_opoh_drug')) {
                    $table->dropColumn('allow_opoh_drug');
                }
                if (Schema::hasColumn('users', 'allow_opoh_doctor')) {
                    $table->dropColumn('allow_opoh_doctor');
                }
            });
        }
    }
};
