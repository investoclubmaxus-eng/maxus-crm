<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->table('candidate_loi_submissions', function (Blueprint $table): void {
            $table->string('aadhaar_ocr_status', 30)->default('not_processed');
            $table->decimal('aadhaar_ocr_confidence', 5, 2)->nullable();
            $table->dateTime('aadhaar_ocr_processed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('candidate_loi_submissions', function (Blueprint $table): void {
            $table->dropColumn([
                'aadhaar_ocr_status',
                'aadhaar_ocr_confidence',
                'aadhaar_ocr_processed_at',
            ]);
        });
    }
};
