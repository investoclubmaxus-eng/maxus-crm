<?php

namespace App\Jobs;

use App\Mail\CompanyRealEstate\AdminHiringApprovalRequestMail;
use App\Mail\CompanyRealEstate\BgvWorkflowMail;
use App\Mail\CompanyRealEstate\CandidateEmploymentFormMail;
use App\Mail\CompanyRealEstate\CandidateLoiAndDocumentRequestMail;
use App\Mail\CompanyRealEstate\CandidateOfferLetterMail;
use App\Mail\CompanyRealEstate\CandidateRejectionMail;
use App\Mail\CompanyRealEstate\HrHiringFinalDecisionMail;
use App\Mail\CompanyRealEstate\ManagementEvaluationSummaryMail;
use App\Models\CandidateOfferLetter;
use App\Models\Company;
use App\Models\HiringApproval;
use App\Models\HiringWorkflowEmailLog;
use App\Models\InterviewRoundHistory;
use App\Models\JobApplication;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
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
        if ($approval) {
            $approval->setAttribute(
                'employment_type',
                DB::connection('tenant')
                    ->table('job_openings')
                    ->where('id', $application->job_id)
                    ->value('employment_type')
            );
        }
        $metadata = $emailLog->metadata ?? [];
        $logoUrl = $this->companyLogoUrl($company->logo_path);
        $loiSentAt = null;
        $offerLetterSentAt = null;

        try {
            if ($emailLog->event_type === 'candidate_offer' && $approval) {
                $loiSentAt = now();
                $metadata = $this->refreshCandidateOfferMetadata($approval, $metadata, $loiSentAt);
            }

            if ($emailLog->event_type === 'candidate_offer_letter' && $approval) {
                $offerLetterSentAt = now();
                $metadata = $this->refreshCandidateOfferLetterMetadata(
                    $company,
                    $approval,
                    $metadata,
                    $offerLetterSentAt
                );
            }

            $mailable = $this->makeMailable(
                $emailLog,
                $application,
                $approval,
                $company->name,
                $logoUrl,
                $metadata
            );

            Mail::to($emailLog->recipient)->send($mailable);

            DB::connection('tenant')->transaction(function () use (
                $emailLog,
                $approval,
                $loiSentAt,
                $offerLetterSentAt,
                $metadata
            ): void {
                $sentAt = $offerLetterSentAt ?? $loiSentAt ?? now();
                HiringWorkflowEmailLog::on('tenant')
                    ->whereKey($emailLog->id)
                    ->update([
                        'status' => 'sent',
                        'sent_at' => $sentAt,
                        'failed_at' => null,
                        'last_error' => null,
                    ]);

                if ($emailLog->event_type === 'candidate_offer' && $approval) {
                    $approval->update([
                        'loi_sent_at' => $loiSentAt,
                        'loi_send_failed_at' => null,
                        'loi_send_error' => null,
                    ]);
                }

                if ($emailLog->event_type === 'candidate_offer_letter' && $approval) {
                    $reference = (string) ($metadata['offer_letter_reference']
                        ?? $approval->offer_letter_reference
                        ?? ('OL-'.$approval->id.'-'.$sentAt->format('Ymd')));
                    $previousStatus = $approval->offer_letter_email_status;
                    $offer = CandidateOfferLetter::on('tenant')
                        ->where('company_id', $approval->company_id)
                        ->where('hiring_approval_id', $approval->id)
                        ->whereKey((int) ($metadata['candidate_offer_letter_id'] ?? 0))
                        ->firstOrFail();
                    $responseExpiresAt = $sentAt->copy()->addHours(48);

                    $offer->update([
                        'status' => 'awaiting_response',
                        'email_status' => 'sent',
                        'recipient_email' => $emailLog->recipient,
                        'sent_at' => $sentAt,
                        'sent_by' => $metadata['sent_by'] ?? null,
                        'response_expires_at' => $responseExpiresAt,
                    ]);

                    $approval->update([
                        'offer_letter_sent_at' => $sentAt,
                        'offer_letter_email_status' => 'sent',
                        'offer_letter_failed_at' => null,
                        'offer_letter_error' => null,
                        'offer_letter_reference' => $reference,
                    ]);

                    InterviewRoundHistory::on('tenant')->create([
                        'application_id' => $emailLog->application_id,
                        'interview_schedule_id' => null,
                        'company_id' => $approval->company_id,
                        'branch_id' => $approval->branch_id,
                        'action' => ($metadata['is_resend'] ?? false)
                            ? 'offer_letter_resent'
                            : 'offer_letter_sent',
                        'old_stage' => 'bgv_approved',
                        'new_stage' => 'offer_letter_sent',
                        'old_value' => [
                            'offer_letter_email_status' => $previousStatus,
                        ],
                        'new_value' => [
                            'offer_letter_email_status' => 'sent',
                            'offer_letter_reference' => $reference,
                            'offer_letter_sent_at' => $sentAt->toIso8601String(),
                            'candidate_offer_letter_id' => $offer->id,
                            'response_expires_at' => $responseExpiresAt->toIso8601String(),
                            'email_log_id' => $emailLog->id,
                        ],
                        'remarks' => ($metadata['is_resend'] ?? false)
                            ? "Formal Offer Letter ({$reference}) resent to candidate."
                            : "Formal Offer Letter ({$reference}) sent to candidate.",
                        'performed_by' => $metadata['sent_by'] ?? null,
                        'created_at' => $sentAt,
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

            if ($emailLog->event_type === 'candidate_offer_letter' && $approval) {
                $offerId = (int) (($emailLog->metadata ?? [])['candidate_offer_letter_id'] ?? 0);
                CandidateOfferLetter::on('tenant')
                    ->where('company_id', $approval->company_id)
                    ->where('hiring_approval_id', $approval->id)
                    ->whereKey($offerId)
                    ->update(['email_status' => 'failed']);

                $approval->update([
                    'offer_letter_email_status' => 'failed',
                    'offer_letter_failed_at' => now(),
                    'offer_letter_error' => $exception->getMessage(),
                ]);
            }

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

            if ($emailLog->event_type === 'candidate_offer_letter' && $emailLog->hiring_approval_id) {
                $offerId = (int) (($emailLog->metadata ?? [])['candidate_offer_letter_id'] ?? 0);
                CandidateOfferLetter::on('tenant')
                    ->where('company_id', $this->companyId)
                    ->where('hiring_approval_id', $emailLog->hiring_approval_id)
                    ->whereKey($offerId)
                    ->update(['email_status' => 'failed']);

                HiringApproval::on('tenant')
                    ->whereKey($emailLog->hiring_approval_id)
                    ->update([
                        'offer_letter_email_status' => 'failed',
                        'offer_letter_failed_at' => now(),
                        'offer_letter_error' => $exception?->getMessage(),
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
            'candidate_offer_letter' => $this->candidateOfferLetterMailable(
                $application,
                $approval,
                $metadata,
                $companyName,
                $companyLogoUrl
            ),
            'candidate_employment_form_invitation',
            'candidate_employment_form_submitted' => $this->candidateEmploymentFormMailable(
                $emailLog->event_type,
                $metadata,
                $companyName
            ),
            'candidate_submission_confirmation',
            'bgv_submission_notification',
            'additional_document_request',
            'bgv_approved_notification',
            'bgv_rejected_notification',
            'bgv_rejected_outcome',
            'bgv_on_hold_notification',
            'bgv_senior_hr_permission' => $this->bgvWorkflowMailable(
                $emailLog->event_type,
                $application,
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
    private function candidateEmploymentFormMailable(
        string $eventType,
        array $metadata,
        string $companyName
    ): CandidateEmploymentFormMail {
        $formUrl = null;
        if ($eventType === 'candidate_employment_form_invitation') {
            if (! isset($metadata['form_url_encrypted'])) {
                throw new RuntimeException('The secure candidate employment form URL is missing from the email record.');
            }

            $formUrl = Crypt::decryptString($metadata['form_url_encrypted']);
        }

        return new CandidateEmploymentFormMail(
            $eventType,
            (string) ($metadata['candidate_name'] ?? 'Candidate'),
            $companyName,
            $formUrl,
            $metadata['form_expires_at'] ?? null
        );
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
            (int) ($metadata['submission_deadline_hours'] ?? HiringApproval::CANDIDATE_LOI_UPLOAD_EXPIRY_HOURS),
            $metadata['hr_contact_email'] ?? null,
            $companyLogoUrl
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function candidateOfferLetterMailable(
        JobApplication $application,
        ?HiringApproval $approval,
        array $metadata,
        string $companyName,
        ?string $companyLogoUrl
    ): CandidateOfferLetterMail {
        $approval = $this->requiredApproval($approval);
        $offer = CandidateOfferLetter::on('tenant')
            ->where('company_id', $approval->company_id)
            ->where('hiring_approval_id', $approval->id)
            ->whereKey((int) ($metadata['candidate_offer_letter_id'] ?? 0))
            ->firstOrFail();

        if (blank($offer->pdf_path) || ! Storage::disk('local')->exists($offer->pdf_path)) {
            throw new RuntimeException('The private offer letter PDF is not available for email attachment.');
        }

        if (! isset($metadata['accept_url_encrypted'], $metadata['decline_url_encrypted'])) {
            throw new RuntimeException('Secure candidate offer response links are missing from the email record.');
        }

        $expiresAt = isset($metadata['response_expires_at'])
            ? Carbon::parse($metadata['response_expires_at'])
                ->timezone((string) ($metadata['company_timezone'] ?? config('app.timezone')))
                ->format('d M Y, h:i A T')
            : null;

        return new CandidateOfferLetterMail(
            $application,
            $approval,
            $companyName,
            $offer->reference,
            $metadata['hr_contact_email'] ?? null,
            $companyLogoUrl,
            $offer->offer_type,
            $offer->pdf_path,
            Crypt::decryptString($metadata['accept_url_encrypted']),
            Crypt::decryptString($metadata['decline_url_encrypted']),
            $expiresAt,
            $offer->stipend_amount === null ? null : (float) $offer->stipend_amount,
            $offer->stipend_period,
            $offer->internship_duration
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function refreshCandidateOfferLetterMetadata(
        Company $company,
        HiringApproval $approval,
        array $metadata,
        Carbon $sentAt
    ): array {
        $offer = CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->where('hiring_approval_id', $approval->id)
            ->whereKey((int) ($metadata['candidate_offer_letter_id'] ?? 0))
            ->firstOrFail();

        if (! isset($metadata['accept_url_encrypted'], $metadata['decline_url_encrypted'])) {
            throw new RuntimeException('Secure candidate offer response links are missing from the email record.');
        }

        $acceptUrl = Crypt::decryptString($metadata['accept_url_encrypted']);
        $declineUrl = Crypt::decryptString($metadata['decline_url_encrypted']);
        $acceptToken = $this->tokenFromOfferResponseUrl($acceptUrl);
        $declineToken = $this->tokenFromOfferResponseUrl($declineUrl);

        if (
            ! hash_equals($acceptToken, $declineToken)
            || ! hash_equals((string) $offer->response_token_hash, hash('sha256', $acceptToken))
        ) {
            throw new RuntimeException('Candidate offer response links do not match the stored offer token.');
        }

        $responseExpiresAt = $sentAt->copy()->addHours(48);
        $metadata['response_expires_at'] = $responseExpiresAt->toIso8601String();
        $metadata['company_timezone'] = $metadata['company_timezone'] ?? config('app.timezone');
        $metadata['candidate_offer_letter_id'] = $offer->id;
        $metadata['offer_letter_reference'] = $offer->reference;
        $metadata['offer_type'] = $offer->offer_type;

        return $metadata;
    }

    private function tokenFromOfferResponseUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            throw new RuntimeException('Candidate offer response URL is invalid.');
        }

        $segments = explode('/', trim($path, '/'));
        $token = end($segments);
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Candidate offer response URL is missing its token.');
        }

        return $token;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function refreshCandidateOfferMetadata(
        HiringApproval $approval,
        array $metadata,
        Carbon $loiSentAt
    ): array {
        if (! isset($metadata['upload_url_encrypted']) || ! is_string($metadata['upload_url_encrypted'])) {
            throw new RuntimeException('The secure candidate upload URL is missing from the offer email record.');
        }

        $uploadUrl = Crypt::decryptString($metadata['upload_url_encrypted']);
        $path = parse_url($uploadUrl, PHP_URL_PATH);

        if (! is_string($path)) {
            throw new RuntimeException('The secure candidate upload URL is missing its token.');
        }

        $pathSegments = explode('/', trim($path, '/'));
        $token = end($pathSegments);

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('The secure candidate upload URL is missing its token.');
        }

        if (! hash_equals((string) $approval->document_upload_token_hash, hash('sha256', $token))) {
            throw new RuntimeException('The secure candidate upload URL does not match the approval token.');
        }

        $expiresAt = $loiSentAt->copy()->addHours(HiringApproval::CANDIDATE_LOI_UPLOAD_EXPIRY_HOURS);
        $approval->update(['document_upload_token_expires_at' => $expiresAt]);
        $metadata['upload_url_encrypted'] = Crypt::encryptString(URL::temporarySignedRoute(
            'candidate-onboarding.show',
            $expiresAt,
            [
                'company' => $approval->company_id,
                'approval' => $approval->id,
                'token' => $token,
            ]
        ));

        return $metadata;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function bgvWorkflowMailable(
        string $eventType,
        JobApplication $application,
        array $metadata,
        string $companyName,
        ?string $companyLogoUrl
    ): BgvWorkflowMail {
        $uploadUrl = isset($metadata['upload_url_encrypted'])
            ? Crypt::decryptString($metadata['upload_url_encrypted'])
            : null;
        unset($metadata['upload_url_encrypted']);

        return new BgvWorkflowMail(
            $eventType,
            $application,
            $companyName,
            $metadata,
            $uploadUrl,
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
