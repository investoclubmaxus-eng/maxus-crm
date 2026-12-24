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
        Schema::connection('tenant')->create('candidate_loi_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')
                ->constrained('job_applications')
                ->restrictOnDelete();
            $table->foreignId('hiring_approval_id')
                ->constrained('hiring_approvals')
                ->restrictOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('status', 30)->default('pending');
            $table->date('bank_statement_period_end');
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('consent_given_at')->nullable();
            $table->dateTime('bank_statement_coverage_confirmed_at')->nullable();
            $table->string('privacy_notice_version', 100)->nullable();
            $table->dateTime('correction_requested_at')->nullable();
            $table->unsignedBigInteger('correction_requested_by')->nullable();
            $table->text('correction_request_remarks')->nullable();
            $table->string('identity_verification_method', 40)->nullable();
            $table->string('identity_verification_status', 30)->default('pending');
            $table->string('identity_verification_provider', 100)->nullable();
            $table->text('identity_verification_reference')->nullable();
            $table->text('identity_verified_name')->nullable();
            $table->dateTime('identity_verified_at')->nullable();
            $table->timestamps();

            $table->index(
                ['company_id', 'branch_id', 'status'],
                'candidate_loi_submissions_scope_status_idx'
            );
            $table->index(['application_id', 'submitted_at'], 'candidate_loi_submissions_application_idx');
            $table->unique(
                'hiring_approval_id',
                'candidate_loi_submissions_approval_unique'
            );
        });

        Schema::connection('tenant')->create('candidate_loi_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_loi_submission_id')
                ->constrained('candidate_loi_submissions')
                ->restrictOnDelete();
            $table->string('document_type', 40);
            $table->date('statement_month')->nullable();
            $table->string('file_path')->unique();
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('file_size');
            $table->string('verification_status', 20)->default('pending');
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->text('verification_remarks')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(
                ['candidate_loi_submission_id', 'document_type'],
                'candidate_loi_documents_type_idx'
            );
            $table->index(
                ['candidate_loi_submission_id', 'statement_month'],
                'candidate_loi_documents_month_idx'
            );
        });

        Schema::connection('tenant')->create('bgv_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_loi_submission_id')
                ->constrained('candidate_loi_submissions')
                ->restrictOnDelete();
            $table->foreignId('application_id')
                ->constrained('job_applications')
                ->restrictOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('status', 30)->default('pending');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'branch_id', 'status'], 'bgv_cases_scope_status_idx');
            $table->index(['application_id', 'status'], 'bgv_cases_application_status_idx');
            $table->unique(
                'candidate_loi_submission_id',
                'bgv_cases_submission_unique'
            );
        });

        Schema::connection('tenant')->create('bgv_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bgv_case_id')
                ->constrained('bgv_cases')
                ->restrictOnDelete();
            $table->string('category', 100);
            $table->string('status', 20)->default('pending');
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();

            $table->unique(['bgv_case_id', 'category'], 'bgv_checks_case_category_unique');
        });

        Schema::connection('tenant')->create('bgv_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bgv_case_id')
                ->constrained('bgv_cases')
                ->restrictOnDelete();
            $table->foreignId('bgv_check_id')
                ->nullable()
                ->constrained('bgv_checks')
                ->restrictOnDelete();
            $table->string('verification_category', 100);
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->text('remarks');
            $table->unsignedBigInteger('reviewer_id');
            $table->string('reviewer_name', 150);
            $table->unsignedBigInteger('exception_approved_by')->nullable();
            $table->string('exception_approved_by_name', 150)->nullable();
            $table->dateTime('exception_approved_at')->nullable();
            $table->text('exception_remarks')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(
                ['bgv_case_id', 'created_at'],
                'bgv_status_histories_case_created_idx'
            );
            $table->index(
                ['bgv_check_id', 'created_at'],
                'bgv_status_histories_check_created_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('bgv_status_histories');
        Schema::connection('tenant')->dropIfExists('bgv_checks');
        Schema::connection('tenant')->dropIfExists('bgv_cases');
        Schema::connection('tenant')->dropIfExists('candidate_loi_documents');
        Schema::connection('tenant')->dropIfExists('candidate_loi_submissions');
    }
};
