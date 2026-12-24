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
        Schema::connection('tenant')->create('employees', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->foreignId('candidate_id')->nullable()->unique()
                ->constrained('candidates')
                ->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->string('phone', 30)->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'email'], 'employees_company_email_unique');
            $table->index(['company_id', 'status'], 'employees_company_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('employees');
    }
};
