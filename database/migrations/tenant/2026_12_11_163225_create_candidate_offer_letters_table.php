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
        Schema::connection('tenant')->create('candidate_offer_letters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hiring_approval_id')
                ->constrained('hiring_approvals')
                ->restrictOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('application_id')
                ->constrained('job_applications')
                ->restrictOnDelete();
            $table->foreignId('template_id')
                ->constrained('offer_letter_templates')
                ->restrictOnDelete();
            $table->foreignId('template_version_id')
                ->constrained('offer_letter_template_versions')
                ->restrictOnDelete();
            $table->unsignedInteger('template_version');
            $table->string('offer_type', 20);
            $table->string('reference', 100)->unique();
            $table->date('offer_date');
            $table->date('joining_date')->nullable();
            $table->decimal('annual_ctc', 12, 2)->nullable();
            $table->decimal('stipend_amount', 12, 2)->nullable();
            $table->string('stipend_period', 40)->nullable();
            $table->string('internship_duration', 100)->nullable();
            $table->string('recipient_email', 255);
            $table->text('pdf_path')->nullable();
            $table->json('placeholder_values')->nullable();
            $table->string('status', 30)->default('generated');
            $table->string('email_status', 20)->default('pending');
            $table->text('generation_error')->nullable();
            $table->dateTime('generated_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->string('response_token_hash', 64)->nullable()->unique();
            $table->dateTime('response_expires_at')->nullable();
            $table->dateTime('responded_at')->nullable();
            $table->text('response_remarks')->nullable();
            $table->string('response_ip', 45)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(
                ['company_id', 'application_id', 'id'],
                'candidate_offer_letters_company_application_idx'
            );
            $table->index(
                ['hiring_approval_id', 'status'],
                'candidate_offer_letters_approval_status_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('candidate_offer_letters');
    }
};
