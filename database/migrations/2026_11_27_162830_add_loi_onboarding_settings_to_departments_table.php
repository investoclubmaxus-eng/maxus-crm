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
        Schema::table('departments', function (Blueprint $table) {
            $table->text('loi_onboarding_instructions')->nullable();
            $table->json('loi_document_checklist')->nullable();
            $table->unsignedSmallInteger('loi_submission_deadline_days')->nullable();
            $table->string('loi_hr_contact_email')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn([
                'loi_onboarding_instructions',
                'loi_document_checklist',
                'loi_submission_deadline_days',
                'loi_hr_contact_email',
            ]);
        });
    }
};
