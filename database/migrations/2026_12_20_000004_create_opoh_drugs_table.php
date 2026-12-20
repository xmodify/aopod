<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('opoh_drugs')) {
            Schema::create('opoh_drugs', function (Blueprint $table) {
                $table->string('drug_code', 20)->primary();
                $table->string('drug_name', 255);
                $table->string('spclty_code', 10)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();

                $table->index(['spclty_code'], 'idx_opoh_drugs_spclty');
                $table->index(['is_active', 'sort_order'], 'idx_opoh_drugs_active');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opoh_drugs');
    }
};
