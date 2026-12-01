<?php

namespace App\Jobs;

use App\Mail\CompanyRealEstate\AdminHiringApprovalRequestMail;
use App\Mail\CompanyRealEstate\CandidateLoiAndDocumentRequestMail;
use App\Mail\CompanyRealEstate\CandidateRejectionMail;
use App\Mail\CompanyRealEstate\HrHiringFinalDecisionMail;
use App\Mail\CompanyRealEstate\ManagementEvaluationSummaryMail;
use App\Models\Company;
use App\Models\HiringApproval;
use App\Models\HiringWorkflowEmailLog;
use App\Models\JobApplication;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SendHiringWorkflowEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(
        public int $companyId,
        public int $emailLogId,
        public int $applicationId,
        public ?int $approvalId
    ) {
        $this->onQueue('emails');
    }

    public function handle(): void
    {
        $company = Company::query()->findOrFail($this->companyId);
        $company->makeCurrent();

        $emailLog = DB::connection('tenant')->transaction(function (): ?HiringWorkflowEmailLog {
            $emailLog = HiringWorkflowEmailLog::on('tenant')
                ->whereKey($this->emailLogId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($emailLog->status === 'sent') {
                return null;
            }

            $emailLog->update([
                'status' => 'sending',
                'last_error' => null,
            ]);

            return $emailLog->fresh();
        });

        if (! $emailLog) {
            return;
        }

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->with(['branch', 'department', 'designation'])
            ->findOrFail($this->applicationId);

        $approval = $this->approvalForEmail($company, $emailLog);
        $metadata = $emailLog->metadata ?? [];
        $logoUrl = $this->companyLogoUrl($company->logo_path);

        try {
            $mailable = $this->makeMailable(
                $emailLog,
                $application,
                $approval,
                $company->name,
                $logoUrl,
                $metadata
            );

            Mail::to($emailLog->recipient)->send($mailable);

            DB::connection('tenant')->transaction(function () use ($emailLog, $approval): void {
                HiringWorkflowEmailLog::on('tenant')
                    ->whereKey($emailLog->id)
                    ->update([
                        'status' => 'sent',
                        'sent_at' => now(),
                        'failed_at' => null,
                        'last_error' => null,
                    ]);

                if ($emailLog->event_type === 'candidate_offer' && $approval) {
                    $approval->update([
                        'loi_sent_at' => now(),
                        'loi_send_failed_at' => null,
                        'loi_send_error' => null,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            HiringWorkflowEmailLog::on('tenant')
                ->whereKey($emailLog->id)
                ->update([
                    'status' => 'queued',
                    'last_error' => $exception->getMessage(),
                ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $company = Company::query()->find($this->companyId);
        if (! $company) {
            Log::error('Hiring workflow email failed after retries; its company no longer exists.', [
                'company_id' => $this->companyId,
                'email_log_id' => $this->emailLogId,
                'exception' => $exception,
            ]);

            return;
        }

        $company->makeCurrent();
        $emailLog = HiringWorkflowEmailLog::on('tenant')->find($this->emailLogId);
        if ($emailLog) {
            $emailLog->update([
                'status' => 'failed',
                'failed_at' => now(),
                'last_error' => $exception?->getMessage() ?? 'The queued email failed without an exception message.',
            ]);

            if ($emailLog->event_type === 'candidate_offer' && $emailLog->hiring_approval_id) {
                HiringApproval::on('tenant')
                    ->whereKey($emailLog->hiring_approval_id)
                    ->update([
                        'loi_send_failed_at' => now(),
                        'loi_send_error' => $exception?->getMessage(),
                    ]);
            }
        }

        Log::error('Hiring workflow email job exhausted its retries.', [
            'company_id' => $this->companyId,
            'email_log_id' => $this->emailLogId,
            'application_id' => $this->applicationId,
            'approval_id' => $this->approvalId,
            'exception' => $exception,
        ]);
    }

    private function approvalForEmail(Company $company, HiringWorkflowEmailLog $emailLog): ?HiringApproval
    {
        if (! $emailLog->hiring_approval_id) {
            return null;
        }

        return HiringApproval::on('tenant')
            ->where('company_id', $company->id)
            ->findOrFail($emailLog->hiring_approval_id);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function makeMailable(
        HiringWorkflowEmailLog $emailLog,
        JobApplication $application,
        ?HiringApproval $approval,
        string $companyName,
        ?string $companyLogoUrl,
        array $metadata
    ): Mailable {
        return match ($emailLog->event_type) {
            'management_evaluation_summary' => new ManagementEvaluationSummaryMail(
                $metadata['report'] ?? [],
                $metadata['decision'] ?? 'not recorded',
                $companyName,
                $companyLogoUrl
            ),
            'management_pass', 'management_on_hold' => new ManagementEvaluationSummaryMail(
                $metadata['report'] ?? [],
                $metadata['decision'] ?? str_replace('management_', '', $emailLog->event_type),
                $companyName,
                $companyLogoUrl
            ),
            'management_rejection' => new CandidateRejectionMail(
                $application,
                'Management Round 3',
                $metadata['feedback'] ?? null,
                $companyName,
                $companyLogoUrl
            ),
            'loi_permission_request' => $this->adminApprovalMailable(
                $application,
                $approval,
                $metadata,
                $companyName,
                $companyLogoUrl
            ),
            'loi_permission_approved', 'loi_permission_rejected' => new HrHiringFinalDecisionMail(
                $application,
                $this->requiredApproval($approval),
                $metadata['decision'] ?? str_replace('loi_permission_', '', $emailLog->event_type),
                $metadata['remarks'] ?? null,
                $companyName,
                $companyLogoUrl
            ),
            'candidate_offer' => $this->candidateOfferMailable(
                $application,
                $approval,
                $metadata,
                $companyName,
                $companyLogoUrl
            ),
            default => throw new RuntimeException("Unsupported hiring workflow email event [{$emailLog->event_type}]."),
        };
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function adminApprovalMailable(
        JobApplication $application,
        ?HiringApproval $approval,
        array $metadata,
        string $companyName,
        ?string $companyLogoUrl
    ): AdminHiringApprovalRequestMail {
        $approval = $this->requiredApproval($approval);
        $reviewUrl = isset($metadata['review_url_encrypted'])
            ? Crypt::decryptString($metadata['review_url_encrypted'])
            : '';

        if ($reviewUrl === '') {
            throw new RuntimeException('The secure Company Admin review URL is missing from the email record.');
        }

        return new AdminHiringApprovalRequestMail(
            $application,
            $approval,
            $metadata['report'] ?? [],
            $reviewUrl.'&decision=approve',
            $reviewUrl.'&decision=reject',
            $companyName,
            $companyLogoUrl
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function candidateOfferMailable(
        JobApplication $application,
        ?HiringApproval $approval,
        array $metadata,
        string $companyName,
        ?string $companyLogoUrl
    ): CandidateLoiAndDocumentRequestMail {
        $approval = $this->requiredApproval($approval);

        if (! isset($metadata['upload_url_encrypted'])) {
            throw new RuntimeException('The secure candidate upload URL is missing from the offer email record.');
        }

        return new CandidateLoiAndDocumentRequestMail(
            $application,
            $approval,
            $companyName,
            Crypt::decryptString($metadata['upload_url_encrypted']),
            $metadata['required_documents'] ?? [],
            $metadata['department_instructions'] ?? null,
            (int) ($metadata['submission_deadline_days'] ?? 7),
            $metadata['hr_contact_email'] ?? null,
            $companyLogoUrl
        );
    }

    private function requiredApproval(?HiringApproval $approval): HiringApproval
    {
        if (! $approval) {
            throw new RuntimeException('This hiring workflow email requires an associated LOI permission request.');
        }

        return $approval;
    }

    private function companyLogoUrl(?string $logoPath): ?string
    {
        if (! $logoPath) {
            return null;
        }

        if (Str::startsWith($logoPath, ['http://', 'https://'])) {
            return $logoPath;
        }

        return asset(Str::startsWith($logoPath, 'storage/')
            ? $logoPath
            : 'storage/'.ltrim($logoPath, '/'));
    }
}
