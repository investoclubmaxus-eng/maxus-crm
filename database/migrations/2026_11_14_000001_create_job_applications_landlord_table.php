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
        if (! Schema::hasTable('job_applications')) {
            Schema::create('job_applications', function (Blueprint $table) {
                $table->id();
                $table->string('application_code', 50)->unique();

                // Applicant details
                $table->string('first_name');
                $table->string('last_name')->nullable();
                $table->string('email')->index();
                $table->string('phone', 30)->index();
                $table->string('alternate_phone', 30)->nullable();
                $table->date('date_of_birth')->nullable();
                $table->string('gender', 30)->nullable();
                $table->string('current_location')->nullable();
                $table->string('highest_qualification')->nullable();
                $table->decimal('total_experience_years', 5, 2)->nullable();
                $table->decimal('current_ctc', 12, 2)->nullable();
                $table->decimal('expected_ctc', 12, 2)->nullable();
                $table->string('resume_path')->nullable();

                // Organization references
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('branch_id')->nullable()->index();
                $table->unsignedBigInteger('job_id')->nullable()->index();
                $table->unsignedBigInteger('designation_id')->nullable()->index();
                $table->unsignedBigInteger('department_id')->nullable()->index();
                $table->unsignedBigInteger('candidate_id')->nullable()->index();

                // Source tracking
                $table->string('source_system', 50)->nullable();
                $table->unsignedBigInteger('source_application_id')->nullable();

                // Application Status & Stage
                $table->string('application_status', 40)->default('submitted')->index();
                $table->string('current_stage', 40)->default('screening')->index();

                $table->text('screening_remarks')->nullable();
                $table->text('rejection_reason')->nullable();

                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('shortlisted_at')->nullable();
                $table->timestamp('promoted_to_candidate_at')->nullable();

                $table->unsignedInteger('job_opening_vacancies')->nullable();

                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();

                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('job_applications');
    }
};
