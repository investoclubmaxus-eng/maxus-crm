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
        Schema::connection('tenant')->table('employees', function (Blueprint $table): void {
            $table->string('employee_code')->nullable()->after('candidate_id');
            $table->string('personal_email')->nullable()->after('email');
            $table->text('employment_profile')->nullable();
            $table->char('employment_form_token_hash', 64)->nullable()->unique();
            $table->timestamp('employment_form_token_expires_at')->nullable();
            $table->timestamp('employment_form_submitted_at')->nullable();
            $table->unique(['company_id', 'employee_code'], 'employees_company_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('employees', function (Blueprint $table): void {
            $table->dropUnique('employees_company_code_unique');
            $table->dropUnique(['employment_form_token_hash']);
            $table->dropColumn([
                'employee_code',
                'personal_email',
                'employment_profile',
                'employment_form_token_hash',
                'employment_form_token_expires_at',
                'employment_form_submitted_at',
            ]);
        });
    }
};
