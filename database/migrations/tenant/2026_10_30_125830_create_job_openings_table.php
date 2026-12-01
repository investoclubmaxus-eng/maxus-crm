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
        Schema::connection('tenant')->create('job_openings', function (Blueprint $table) {
            $table->id();

            // Unique vacancy code
            $table->string('job_code', 50)->unique();

            // Company and branch references (central company IDs)
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('branch_id')->index();

            // Vacancy details
            $table->string('job_title');
            $table->unsignedBigInteger('department_id')->nullable()->index();
            $table->unsignedBigInteger('designation_id')->nullable()->index();

            $table->unsignedSmallInteger('vacancies')->default(1);

            // Employment details
            $table->string('employment_type', 40)->nullable();
            $table->unsignedSmallInteger('experience_min')->nullable();
            $table->unsignedSmallInteger('experience_max')->nullable();

            // Salary range
            $table->decimal('salary_min', 12, 2)->nullable();
            $table->decimal('salary_max', 12, 2)->nullable();
            $table->string('currency', 3)->default('INR');

            // Job description
            $table->longText('job_description')->nullable();
            $table->longText('responsibilities')->nullable();
            $table->longText('qualifications')->nullable();
            $table->json('skills')->nullable();

            // Publication details
            $table->date('published_at')->nullable();
            $table->date('application_deadline')->nullable();

            // Vacancy lifecycle
            $table->string('status', 30)->default('draft');
            // draft, published, closed, cancelled

            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(
                ['company_id', 'branch_id', 'status'],
                'job_openings_company_branch_status_idx'
            );

            $table->index(
                ['status', 'application_deadline'],
                'job_openings_status_deadline_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('job_openings');
    }
};
