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
        Schema::connection('tenant')->create('job_applications', function (Blueprint $table) {
            $table->id();

            $table->string('application_code', 40)->unique();

            // Applicant details collected from the public form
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

            // Central database references; validate in Laravel
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');

            // References to job-related records in the tenant database
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('designation_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();

            // Filled only after hiring approval and Candidate creation/linking
            $table->unsignedBigInteger('candidate_id')->nullable()->index();

            $table->string('application_status', 40)->default('submitted');
            $table->string('current_stage', 40)->default('screening');

            $table->text('screening_remarks')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('shortlisted_at')->nullable();
            $table->timestamp('promoted_to_candidate_at')->nullable();

            // Central user IDs; no cross-database foreign keys
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(
                ['company_id', 'branch_id', 'application_status'],
                'job_app_company_branch_status_idx'
            );

            $table->index(
                ['company_id', 'branch_id', 'current_stage'],
                'job_app_company_branch_stage_idx'
            );

            $table->index(
                ['job_id', 'application_status'],
                'job_app_job_status_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('job_applications');
    }
};
