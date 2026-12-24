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
            $table->text('pan_name')->nullable();
            $table->text('pan_number')->nullable();
            $table->string('pan_ocr_status', 30)->default('not_processed');
            $table->decimal('pan_ocr_confidence', 5, 2)->nullable();
            $table->dateTime('pan_ocr_processed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('candidate_loi_submissions', function (Blueprint $table): void {
            $table->dropColumn([
                'pan_name',
                'pan_number',
                'pan_ocr_status',
                'pan_ocr_confidence',
                'pan_ocr_processed_at',
            ]);
        });
    }
};
