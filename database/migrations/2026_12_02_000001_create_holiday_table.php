<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ปฏิทินวันหยุดราชการ (ตรงกับ docs/extracted_schemas.json) เสาร์-อาทิตย์ไม่ต้องบันทึก */
    public function up(): void
    {
        if (!Schema::hasTable('holiday')) {
            Schema::create('holiday', function (Blueprint $table) {
                $table->date('holiday_date')->primary();
                $table->string('name');
                // manual = กรอกเอง, download = ดึงจากปฏิทินออนไลน์
                $table->string('source', 20)->default('manual');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday');
    }
};
