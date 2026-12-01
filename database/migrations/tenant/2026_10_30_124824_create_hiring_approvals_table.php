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
        Schema::connection('tenant')->create('hiring_approvals', function (Blueprint $table) {
            $table->id();

            $table->foreignId('application_id')
                ->unique()
                ->constrained('job_applications')
                ->restrictOnDelete();

            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');

            $table->unsignedBigInteger('designation_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();

            $table->decimal('proposed_ctc', 12, 2)->nullable();
            $table->string('currency', 3)->default('INR');

            $table->date('proposed_joining_date')->nullable();
            $table->string('employment_type', 40)->nullable();
            $table->string('work_location')->nullable();

            $table->string('status', 30)->default('pending');
            // pending, approved, rejected, cancelled

            $table->unsignedBigInteger('requested_by')->nullable();
            $table->dateTime('requested_at')->nullable();

            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();

            $table->text('remarks')->nullable();

            $table->timestamps();

            $table->index(
                ['company_id', 'branch_id', 'status'],
                'hiring_approval_scope_status_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('hiring_approvals');

    }
};
