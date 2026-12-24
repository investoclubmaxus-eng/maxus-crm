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
        Schema::connection('tenant')->create('candidates', function (Blueprint $table): void {
            $table->id();
            $table->string('candidate_code', 30)->nullable();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('loi_submission_id')->nullable();
            $table->unsignedBigInteger('bgv_case_id')->nullable();
            $table->unsignedBigInteger('offer_letter_id');
            $table->string('candidate_name', 255);
            $table->string('email', 255);
            $table->string('phone', 30);
            $table->text('address')->nullable();
            $table->text('aadhaar_name')->nullable();
            $table->text('aadhaar_last_four')->nullable();
            $table->text('pan_name')->nullable();
            $table->text('pan_number')->nullable();
            $table->decimal('experience_years', 5, 2)->default(0);
            $table->unsignedSmallInteger('experience_months')->default(0);
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('designation_id')->nullable();
            $table->unsignedBigInteger('grade_id')->nullable();
            $table->string('employment_type', 40)->nullable();
            $table->decimal('proposed_salary', 12, 2)->nullable();
            $table->string('currency', 3)->default('INR');
            $table->date('joining_date');
            $table->unsignedBigInteger('reporting_manager_id')->nullable();
            $table->string('reporting_manager_email', 255)->nullable();
            $table->string('candidate_status', 30)->default('created');
            $table->string('offer_status', 30)->default('accepted');
            $table->string('bgv_status', 30)->default('approved');
            $table->string('login_email', 255)->nullable();
            $table->unsignedBigInteger('login_user_id')->nullable();
            $table->string('account_status', 30)->default('not_requested');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['application_id'], 'candidates_application_unique');
            $table->unique(['offer_letter_id'], 'candidates_offer_letter_unique');
            $table->unique(['company_id', 'candidate_code'], 'candidates_company_code_unique');
            $table->unique(['email'], 'candidates_email_unique');
            $table->index(['company_id', 'branch_id', 'candidate_status'], 'candidates_scope_status_idx');
            $table->index(['company_id', 'department_id', 'designation_id'], 'candidates_scope_department_idx');
            $table->index(['company_id', 'joining_date'], 'candidates_company_joining_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('candidates');
    }
};
