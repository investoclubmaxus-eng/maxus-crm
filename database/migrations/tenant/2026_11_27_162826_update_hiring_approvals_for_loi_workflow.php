<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table): void {
            // Add an index starting with application_id BEFORE dropping the unique index
            $table->index(['application_id', 'status'], 'hiring_approvals_application_status_idx');
            $table->dropUnique('hiring_approvals_application_id_unique');

            $table->unsignedBigInteger('pending_application_key')->nullable()->unique();
            $table->dateTime('approval_token_expires_at')->nullable();
            $table->string('requester_name', 150)->nullable();
            $table->text('management_remarks')->nullable();
            $table->text('request_remarks')->nullable();
            $table->text('compensation_details')->nullable();
            $table->json('evaluation_report_reference')->nullable();
            $table->string('approved_by_name', 150)->nullable();
            $table->text('approval_remarks')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->string('rejected_by_name', 150)->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->text('rejection_remarks')->nullable();
            $table->decimal('approved_ctc', 12, 2)->nullable();
            $table->date('approved_joining_date')->nullable();
            $table->dateTime('loi_send_requested_at')->nullable();
            $table->dateTime('loi_sent_at')->nullable();
            $table->unsignedBigInteger('loi_sent_by')->nullable();
            $table->string('loi_sent_by_name', 150)->nullable();
            $table->dateTime('loi_send_failed_at')->nullable();
            $table->text('loi_send_error')->nullable();
            $table->string('document_upload_token_hash', 64)->nullable()->unique();
            $table->dateTime('document_upload_token_expires_at')->nullable();
            $table->json('required_documents_snapshot')->nullable();
            $table->text('department_instructions_snapshot')->nullable();
            $table->unsignedSmallInteger('submission_deadline_days_snapshot')->nullable();
            $table->string('hr_contact_email_snapshot')->nullable();
        });

        DB::connection('tenant')
            ->table('hiring_approvals')
            ->where('status', 'pending')
            ->update(['pending_application_key' => DB::raw('application_id')]);

        DB::connection('tenant')
            ->table('hiring_approvals')
            ->whereNotNull('approval_token')
            ->whereNull('approval_token_expires_at')
            ->update(['approval_token_expires_at' => now()->addDays(7)]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $duplicateApplications = DB::connection('tenant')
            ->table('hiring_approvals')
            ->select('application_id')
            ->groupBy('application_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateApplications) {
            throw new RuntimeException('Cannot restore the unique application constraint while hiring approval history contains multiple requests.');
        }

        Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table): void {
            $table->unique('application_id');
            $table->dropIndex('hiring_approvals_application_status_idx');
            $table->dropUnique('hiring_approvals_pending_application_key_unique');
            $table->dropUnique('hiring_approvals_document_upload_token_hash_unique');
            $table->dropColumn([
                'pending_application_key',
                'approval_token_expires_at',
                'requester_name',
                'management_remarks',
                'request_remarks',
                'compensation_details',
                'evaluation_report_reference',
                'approved_by_name',
                'approval_remarks',
                'rejected_by',
                'rejected_by_name',
                'rejected_at',
                'rejection_remarks',
                'approved_ctc',
                'approved_joining_date',
                'loi_send_requested_at',
                'loi_sent_at',
                'loi_sent_by',
                'loi_sent_by_name',
                'loi_send_failed_at',
                'loi_send_error',
                'document_upload_token_hash',
                'document_upload_token_expires_at',
                'required_documents_snapshot',
                'department_instructions_snapshot',
                'submission_deadline_days_snapshot',
                'hr_contact_email_snapshot',
            ]);
        });
    }
};
