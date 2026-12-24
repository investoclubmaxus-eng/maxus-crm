<?php

namespace App\Services\CompanyRealEstate;

use App\Jobs\SendHiringWorkflowEmail;
use App\Mail\CompanyRealEstate\CandidateOfferLetterMail;
use App\Models\BgvCase;
use App\Models\BgvCheck;
use App\Models\BgvStatusHistory;
use App\Models\Branch;
use App\Models\CandidateLoiDocument;
use App\Models\CandidateLoiSubmission;
use App\Models\CandidateOfferLetter;
use App\Models\Company;
use App\Models\DateTimeSetting;
use App\Models\Department;
use App\Models\Designation;
use App\Models\HiringApproval;
use App\Models\HiringWorkflowEmailLog;
use App\Models\InterviewRoundHistory;
use App\Models\InterviewSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BgvService
{
    public function __construct(
        private HiringWorkflowService $hiringWorkflowService,
        private CandidateOfferLetterService $candidateOfferLetterService
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getCases(Company $company, User $user, array $filters): array
    {
        $company->makeCurrent();

        $baseQuery = $this->queueQuery($company, $user);
        $stats = (clone $baseQuery)
            ->leftJoin(
                'candidate_loi_submissions as queue_submissions',
                'queue_submissions.hiring_approval_id',
                '=',
                'hiring_approvals.id'
            )
            ->leftJoin(
                'bgv_cases',
                'bgv_cases.candidate_loi_submission_id',
                '=',
                'queue_submissions.id'
            )
            ->selectRaw("
                COUNT(*) AS total,
                SUM(CASE WHEN COALESCE(bgv_cases.status, 'pending') = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN bgv_cases.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
                SUM(CASE WHEN bgv_cases.status = 'on_hold' THEN 1 ELSE 0 END) AS on_hold,
                SUM(CASE WHEN bgv_cases.status = 'approved' THEN 1 ELSE 0 END) AS approved,
                SUM(CASE WHEN bgv_cases.status = 'rejected' THEN 1 ELSE 0 END) AS rejected
            ")
            ->first();

        $query = clone $baseQuery;
        $query
            ->leftJoin(
                'candidate_loi_submissions as queue_submissions',
                'queue_submissions.hiring_approval_id',
                '=',
                'hiring_approvals.id'
            )
            ->leftJoin(
                'bgv_cases',
                'bgv_cases.candidate_loi_submission_id',
                '=',
                'queue_submissions.id'
            )
            ->addSelect([
                'hiring_approvals.*',
                'queue_submissions.id as queue_submission_id',
                'queue_submissions.status as queue_submission_status',
                'queue_submissions.submitted_at as queue_submission_submitted_at',
                'queue_submissions.expired_at as queue_submission_expired_at',
                'bgv_cases.id as queue_case_id',
                'bgv_cases.status as queue_case_status',
            ]);
        $this->applyQueueFilters($query, $filters);

        $cases = $query
            ->with([
                'application:id,application_code,first_name,last_name,email,phone,company_id,branch_id,job_id,department_id,designation_id',
                'application.branch:id,name',
                'application.department:id,name',
                'application.designation:id,name',
                'application.interviewSchedules' => fn (HasMany $scheduleQuery) => $scheduleQuery
                    ->reorder()
                    ->select('id', 'application_id', 'round_type', 'attempt_number', 'round_status', 'status')
                    ->orderByDesc('attempt_number')
                    ->orderByDesc('id'),
                'application.interviewSchedules.latestEvaluation',
            ])
            ->orderByRaw('COALESCE(bgv_cases.updated_at, hiring_approvals.loi_sent_at) DESC')
            ->orderByDesc('hiring_approvals.id')
            ->paginate($filters['per_page'], ['hiring_approvals.*'], 'page', $filters['page']);

        $timezone = $this->companyTimezone();
        $this->markExpiredUnsubmittedSubmissions($cases->getCollection());
        $latestOffers = $this->candidateOfferLetterService
            ->latestForApprovals($company, $cases->getCollection()->pluck('id')->map(fn ($id): int => (int) $id)->all())
            ->keyBy('hiring_approval_id');

        return [
            'data' => $cases->getCollection()
                ->map(fn (HiringApproval $approval): array => $this->formatQueueEntry(
                    $approval,
                    $company,
                    $timezone,
                    $latestOffers->get($approval->id)
                ))
                ->values()
                ->all(),
            'stats' => [
                'total' => (int) $stats->total,
                'pending' => (int) $stats->pending,
                'in_progress' => (int) $stats->in_progress,
                'on_hold' => (int) $stats->on_hold,
                'approved' => (int) $stats->approved,
                'rejected' => (int) $stats->rejected,
            ],
            'pagination' => [
                'current_page' => $cases->currentPage(),
                'last_page' => $cases->lastPage(),
                'per_page' => $cases->perPage(),
                'total' => $cases->total(),
            ],
            'filters' => [
                'companies' => $this->companyOptions($user),
                'branches' => $this->branchOptions($company, $user),
                'departments' => Department::query()
                    ->where('company_id', $company->id)
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'designations' => Designation::query()
                    ->where('company_id', $company->id)
                    ->orderBy('name')
                    ->get(['id', 'name']),
            ],
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
                'timezone' => $timezone,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function resendLoiForm(Company $company, User $user, int $approvalId): array
    {
        $company->makeCurrent();
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);

        $result = DB::connection('tenant')->transaction(function () use ($company, $user, $approvalId): array {
            $approval = $this->queueQuery($company, $user)
                ->whereKey($approvalId)
                ->with(['application.branch', 'application.department', 'application.designation'])
                ->lockForUpdate()
                ->firstOrFail();

            $application = $approval->application;
            if (! $application || ! $application->email) {
                throw ValidationException::withMessages([
                    'candidate' => ['The candidate does not have an email address.'],
                ]);
            }

            $submission = CandidateLoiSubmission::on('tenant')
                ->where('hiring_approval_id', $approval->id)
                ->lockForUpdate()
                ->first();

            if (
                $submission
                && ($submission->submitted_at !== null || in_array($submission->status, ['received', 'submitted'], true))
            ) {
                abort(409, 'Candidate documents have already been received for this LOI.');
            }

            $now = now();
            $previousExpiresAt = $approval->document_upload_token_expires_at;
            $previousSubmissionStatus = $submission?->status ?? 'pending';
            $expiresAt = $now->copy()->addHours(HiringApproval::CANDIDATE_LOI_UPLOAD_EXPIRY_HOURS);
            $rawUploadToken = Str::random(64);

            $approval->update([
                'document_upload_token_hash' => hash('sha256', $rawUploadToken),
                'document_upload_token_expires_at' => $expiresAt,
                'loi_send_requested_at' => $now,
                'loi_sent_by' => $user->id,
                'loi_sent_by_name' => $user->name,
                'loi_send_failed_at' => null,
                'loi_send_error' => null,
            ]);

            if ($submission) {
                $submission->update([
                    'status' => 'pending',
                    'expired_at' => null,
                ]);
            }

            $uploadUrl = URL::temporarySignedRoute(
                'candidate-onboarding.show',
                $expiresAt,
                [
                    'company' => $company->id,
                    'approval' => $approval->id,
                    'token' => $rawUploadToken,
                ]
            );

            $requiredDocuments = is_array($approval->required_documents_snapshot)
                ? $approval->required_documents_snapshot
                : [];
            if ((float) ($application->total_experience_years ?? 0) > 0
                && ! in_array('Previous employer offer letter', $requiredDocuments, true)) {
                $requiredDocuments[] = 'Previous employer offer letter';
            }

            $hrContactEmail = $approval->hr_contact_email_snapshot
                ?: $application->department?->hr_contact_email
                ?: $company->email;

            $emailLog = HiringWorkflowEmailLog::on('tenant')->create([
                'application_id' => $application->id,
                'hiring_approval_id' => $approval->id,
                'event_type' => 'candidate_offer',
                'recipient' => $application->email,
                'notification_key' => 'candidate_offer:'.$approval->id.':resend:'.Str::uuid(),
                'status' => 'queued',
                'queued_at' => $now,
                'metadata' => [
                    'upload_url_encrypted' => Crypt::encryptString($uploadUrl),
                    'required_documents' => $requiredDocuments,
                    'department_instructions' => $approval->department_instructions_snapshot,
                    'submission_deadline_hours' => HiringApproval::CANDIDATE_LOI_UPLOAD_EXPIRY_HOURS,
                    'hr_contact_email' => $hrContactEmail,
                    'sent_by' => $user->id,
                    'sent_by_name' => $user->name,
                    'is_resend' => true,
                ],
            ]);

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => null,
                'company_id' => $company->id,
                'branch_id' => $application->branch_id,
                'action' => 'loi_form_resent',
                'old_stage' => 'loi_'.$previousSubmissionStatus,
                'new_stage' => 'loi_pending',
                'old_value' => [
                    'document_status' => $previousSubmissionStatus,
                    'previous_expires_at' => $previousExpiresAt?->toIso8601String(),
                ],
                'new_value' => [
                    'document_status' => 'pending',
                    'new_expires_at' => $expiresAt->toIso8601String(),
                    'email_log_id' => $emailLog->id,
                ],
                'remarks' => 'Authorized HR resent the LOI document upload link with a new 48-hour expiry.',
                'performed_by' => $user->id,
                'created_at' => $now,
            ]);

            return [
                'email_log' => $emailLog,
                'application' => $application,
                'approval' => $approval->fresh(),
            ];
        });

        SendHiringWorkflowEmail::dispatch(
            (int) $company->id,
            (int) $result['email_log']->id,
            (int) $result['application']->id,
            (int) $result['approval']->id
        );

        return [
            'approval_id' => $result['approval']->id,
            'document_submission_status' => 'pending',
            'loi_expires_at' => $result['approval']->document_upload_token_expires_at?->toIso8601String(),
            'email_status' => $result['email_log']->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function previewOfferLetter(Company $company, User $user, int $approvalId): array
    {
        $company->makeCurrent();
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);

        $approval = $this->queueQuery($company, $user)
            ->whereKey($approvalId)
            ->with([
                'application.branch',
                'application.department',
                'application.designation',
                'candidateLoiSubmission.bgvCase',
            ])
            ->firstOrFail();

        $application = $approval->application;
        $bgvCase = $approval->candidateLoiSubmission?->bgvCase;
        $timezone = $this->companyTimezone();
        $eligibility = $this->evaluateOfferLetterEligibility($approval, $bgvCase?->status ?? 'pending', $timezone);
        $prepared = $this->candidateOfferLetterService->prepare(
            $company,
            $application,
            $approval,
            $timezone
        );
        $reference = $approval->offer_letter_reference
            ?: 'OL-'.$approval->id.'-'.Carbon::now($timezone)->format('Ymd');
        $hrContactEmail = $approval->hr_contact_email_snapshot
            ?: $application?->department?->hr_contact_email
            ?: $company->email;
        $companyLogoUrl = $company->logo_path
            ? (Str::startsWith($company->logo_path, ['http://', 'https://'])
                ? $company->logo_path
                : asset(Str::startsWith($company->logo_path, 'storage/')
                    ? $company->logo_path
                    : 'storage/'.ltrim($company->logo_path, '/')))
            : null;
        $previewToken = str_repeat('P', 64);

        $renderedHtml = (new CandidateOfferLetterMail(
            $application,
            $approval,
            $company->name,
            $reference,
            $hrContactEmail,
            $companyLogoUrl,
            $prepared['offer_type'],
            null,
            route('candidate-offer-letter.response.show', [
                'company' => $company->id,
                'token' => $previewToken,
                'decision' => 'accepted',
            ]),
            route('candidate-offer-letter.response.show', [
                'company' => $company->id,
                'token' => $previewToken,
                'decision' => 'declined',
            ]),
            null,
            $prepared['stipend_amount'] === null ? null : (float) $prepared['stipend_amount'],
            $prepared['stipend_period'],
            $prepared['internship_duration']
        ))->render();

        return [
            'approval_id' => $approval->id,
            'application_id' => $application?->id,
            'candidate_name' => $application?->full_name,
            'email' => $application?->email,
            'designation' => $application?->designation?->name,
            'department' => $application?->department?->name,
            'company' => $company->name,
            'branch' => $approval->work_location ?: $application?->branch?->name,
            'approved_salary' => $prepared['annual_ctc'],
            'offer_type' => $prepared['offer_type'],
            'offer_template_version' => $prepared['version']->version,
            'stipend_amount' => $prepared['stipend_amount'],
            'stipend_period' => $prepared['stipend_period'],
            'internship_duration' => $prepared['internship_duration'],
            'reporting_location' => $prepared['location']['reporting_location'],
            'rendered_offer_html' => $prepared['rendered_content_html'],
            'currency' => $approval->currency ?? 'INR',
            'joining_date' => $eligibility['joining_date'],
            'days_remaining' => $eligibility['days_remaining'],
            'bgv_status' => $bgvCase?->status ?? 'pending',
            'offer_letter_status' => $eligibility['status'],
            'offer_letter_eligible' => $eligibility['eligible'],
            'offer_send_days_left' => $eligibility['send_days_left'],
            'offer_letter_reference' => $reference,
            'offer_letter_sent_at' => $approval->offer_letter_sent_at?->copy()->timezone($timezone)->toIso8601String(),
            'offer_letter_email_status' => $approval->offer_letter_email_status,
            'offer_letter_error' => $approval->offer_letter_error,
            'rendered_html' => $renderedHtml,
        ];
    }

    /**
     * @return array{path: string, name: string}
     */
    public function privateOfferLetterPdf(
        Company $company,
        User $user,
        int $approvalId,
        int $offerLetterId
    ): array {
        $company->makeCurrent();
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);

        $approval = $this->queueQuery($company, $user)
            ->whereKey($approvalId)
            ->firstOrFail();
        $offerLetter = CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->where('hiring_approval_id', $approval->id)
            ->whereKey($offerLetterId)
            ->firstOrFail();

        return $this->candidateOfferLetterService->privatePdfPath($company, $offerLetter->id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function offerLetterHistory(Company $company, User $user, int $approvalId): array
    {
        $company->makeCurrent();
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        if (! Schema::connection('tenant')->hasTable('candidate_offer_letters')) {
            return [];
        }

        $approval = $this->queueQuery($company, $user)
            ->whereKey($approvalId)
            ->firstOrFail();
        $timezone = $this->companyTimezone();

        return CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->where('hiring_approval_id', $approval->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (CandidateOfferLetter $offerLetter): array => [
                'id' => $offerLetter->id,
                'reference' => $offerLetter->reference,
                'offer_type' => $offerLetter->offer_type,
                'status' => $offerLetter->status,
                'email_status' => $offerLetter->email_status,
                'template_version' => $offerLetter->template_version,
                'offer_date' => $offerLetter->offer_date?->format('Y-m-d'),
                'joining_date' => $offerLetter->joining_date?->format('Y-m-d'),
                'annual_ctc' => $offerLetter->annual_ctc,
                'stipend_amount' => $offerLetter->stipend_amount,
                'stipend_period' => $offerLetter->stipend_period,
                'has_pdf' => filled($offerLetter->pdf_path),
                'generated_at' => $offerLetter->generated_at?->copy()->timezone($timezone)->toIso8601String(),
                'sent_at' => $offerLetter->sent_at?->copy()->timezone($timezone)->toIso8601String(),
                'response_expires_at' => $offerLetter->response_expires_at?->copy()->timezone($timezone)->toIso8601String(),
                'responded_at' => $offerLetter->responded_at?->copy()->timezone($timezone)->toIso8601String(),
                'response_remarks' => $offerLetter->response_remarks,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function sendOfferLetter(
        Company $company,
        User $user,
        int $approvalId,
        bool $isResend = false
    ): array {
        $company->makeCurrent();
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);

        $timezone = $this->companyTimezone();

        $result = DB::connection('tenant')->transaction(function () use (
            $company,
            $user,
            $approvalId,
            $isResend,
            $timezone
        ): array {
            $approval = $this->queueQuery($company, $user)
                ->whereKey($approvalId)
                ->with([
                    'application.branch',
                    'application.department',
                    'application.designation',
                    'candidateLoiSubmission.bgvCase',
                ])
                ->lockForUpdate()
                ->firstOrFail();

            $application = $approval->application;
            $submission = $approval->candidateLoiSubmission;
            $bgvCase = $submission?->bgvCase;

            if (! $bgvCase || $bgvCase->status !== 'approved') {
                throw ValidationException::withMessages([
                    'bgv_status' => ['Offer letter can only be sent after BGV status is Approved.'],
                ]);
            }

            if (! $application || ! $application->email) {
                throw ValidationException::withMessages([
                    'candidate' => ['The candidate does not have an email address.'],
                ]);
            }

            $eligibility = $this->evaluateOfferLetterEligibility($approval, $bgvCase->status, $timezone);
            if ($eligibility['days_remaining'] === null) {
                throw ValidationException::withMessages([
                    'joining_date' => ['Approved joining date is missing for this candidate.'],
                ]);
            }

            if ($eligibility['days_remaining'] < 0) {
                throw ValidationException::withMessages([
                    'joining_date' => ['The joining date has already passed; offer letter cannot be sent.'],
                ]);
            }

            if ($eligibility['days_remaining'] > HiringApproval::OFFER_LETTER_WINDOW_DAYS) {
                throw ValidationException::withMessages([
                    'joining_date' => ['Offer letter can only be sent within 10 days of the joining date.'],
                ]);
            }

            $minSendDaysRemaining = HiringApproval::OFFER_LETTER_WINDOW_DAYS - HiringApproval::OFFER_LETTER_SEND_WINDOW_DAYS + 1;
            if (
                $eligibility['days_remaining'] < $minSendDaysRemaining
                && ! ($approval->offer_letter_email_status === 'sent' && $isResend)
            ) {
                throw ValidationException::withMessages([
                    'joining_date' => ['The 4-day offer letter send window has expired; offer letter was not sent on time.'],
                ]);
            }

            if (in_array($approval->offer_letter_email_status, ['queued', 'sending'], true)) {
                abort(409, 'The offer letter email is already queued or being sent.');
            }

            $isRetry = $approval->offer_letter_email_status === 'failed';
            if (
                $approval->offer_letter_email_status === 'sent'
                && $approval->offer_letter_sent_at !== null
                && ! $isResend
            ) {
                abort(409, 'The offer letter has already been sent. Use resend to send it again.');
            }

            $now = now();
            $hrContactEmail = $approval->hr_contact_email_snapshot
                ?: $application->department?->hr_contact_email
                ?: $company->email;
            $emailLog = null;
            $offer = null;
            if ($isRetry) {
                $emailLog = HiringWorkflowEmailLog::on('tenant')
                    ->where('hiring_approval_id', $approval->id)
                    ->where('event_type', 'candidate_offer_letter')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if (! $emailLog) {
                    throw ValidationException::withMessages([
                        'offer_letter' => ['The failed offer email record could not be found for retry.'],
                    ]);
                }

                $metadata = $emailLog->metadata ?? [];
                $offerId = (int) ($metadata['candidate_offer_letter_id'] ?? 0);
                $offer = CandidateOfferLetter::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('hiring_approval_id', $approval->id)
                    ->whereKey($offerId)
                    ->first();

                if (! $offer || blank($offer->pdf_path) || ! Storage::disk('local')->exists($offer->pdf_path)) {
                    throw ValidationException::withMessages([
                        'offer_letter' => ['The previously generated private offer PDF is unavailable; issue a new offer instead.'],
                    ]);
                }

                $acceptUrl = isset($metadata['accept_url_encrypted'])
                    ? Crypt::decryptString($metadata['accept_url_encrypted'])
                    : null;
                $declineUrl = isset($metadata['decline_url_encrypted'])
                    ? Crypt::decryptString($metadata['decline_url_encrypted'])
                    : null;

                if (! $acceptUrl || ! $declineUrl) {
                    $responseToken = $this->candidateOfferLetterService->issueResponseToken($offer);
                    [$acceptUrl, $declineUrl] = $this->offerResponseUrls($company, $responseToken);
                }

                $reference = $offer->reference;
                $metadata = [
                    ...$metadata,
                    'candidate_offer_letter_id' => $offer->id,
                    'offer_letter_reference' => $reference,
                    'offer_type' => $offer->offer_type,
                    'accept_url_encrypted' => Crypt::encryptString($acceptUrl),
                    'decline_url_encrypted' => Crypt::encryptString($declineUrl),
                    'hr_contact_email' => $hrContactEmail,
                    'sent_by' => $user->id,
                    'sent_by_name' => $user->name,
                    'company_timezone' => $timezone,
                    'is_resend' => false,
                ];

                $emailLog->update([
                    'recipient' => $application->email,
                    'status' => 'queued',
                    'queued_at' => $now,
                    'failed_at' => null,
                    'last_error' => null,
                    'metadata' => $metadata,
                ]);
            }

            if (! $emailLog) {
                $generated = $this->candidateOfferLetterService->generate(
                    $company,
                    $user,
                    $application,
                    $approval,
                    $timezone
                );
                $offer = $generated['offer'];
                if ($isResend) {
                    $this->candidateOfferLetterService->withdrawPendingOffers($company, $approval->id);
                }

                [$acceptUrl, $declineUrl] = $this->offerResponseUrls($company, $generated['token']);
                $reference = $offer->reference;
                $metadata = [
                    'candidate_offer_letter_id' => $offer->id,
                    'offer_letter_reference' => $reference,
                    'offer_type' => $offer->offer_type,
                    'accept_url_encrypted' => Crypt::encryptString($acceptUrl),
                    'decline_url_encrypted' => Crypt::encryptString($declineUrl),
                    'hr_contact_email' => $hrContactEmail,
                    'sent_by' => $user->id,
                    'sent_by_name' => $user->name,
                    'company_timezone' => $timezone,
                    'is_resend' => $isResend,
                ];
                $emailLog = HiringWorkflowEmailLog::on('tenant')->create([
                    'application_id' => $application->id,
                    'hiring_approval_id' => $approval->id,
                    'event_type' => 'candidate_offer_letter',
                    'recipient' => $application->email,
                    'notification_key' => 'candidate_offer_letter:'.$approval->id.':'.Str::uuid(),
                    'status' => 'queued',
                    'queued_at' => $now,
                    'metadata' => $metadata,
                ]);
            }

            $offer->update([
                'email_status' => 'queued',
                'recipient_email' => $application->email,
            ]);
            $previousOfferStatus = $approval->offer_letter_email_status ?? 'not_sent';

            $approval->update([
                'offer_letter_requested_at' => $now,
                'offer_letter_sent_by' => $user->id,
                'offer_letter_sent_by_name' => $user->name,
                'offer_letter_email_status' => 'queued',
                'offer_letter_failed_at' => null,
                'offer_letter_error' => null,
                'offer_letter_reference' => $reference,
            ]);

            BgvStatusHistory::on('tenant')->create([
                'bgv_case_id' => $bgvCase->id,
                'verification_category' => 'offer_letter',
                'old_status' => $previousOfferStatus,
                'new_status' => 'queued',
                'remarks' => $isResend
                    ? "Offer letter resend requested ({$reference})."
                    : ($isRetry
                        ? "Offer letter retry requested ({$reference})."
                        : "Offer letter send requested ({$reference})."),
                'reviewer_id' => $user->id,
                'reviewer_name' => $user->name,
                'created_at' => $now,
            ]);

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => null,
                'company_id' => $company->id,
                'branch_id' => $application->branch_id,
                'action' => $isResend ? 'offer_letter_resend_requested' : 'offer_letter_send_requested',
                'old_stage' => 'bgv_approved',
                'new_stage' => 'offer_letter_queued',
                'old_value' => ['offer_letter_email_status' => $previousOfferStatus],
                'new_value' => [
                    'offer_letter_email_status' => 'queued',
                    'offer_letter_reference' => $reference,
                    'email_log_id' => $emailLog->id,
                ],
                'remarks' => $isResend
                    ? "Offer letter ({$reference}) queued for resend."
                    : "Offer letter ({$reference}) queued for delivery.",
                'performed_by' => $user->id,
                'created_at' => $now,
            ]);

            return [
                'email_log' => $emailLog,
                'application' => $application,
                'approval' => $approval->fresh(),
                'offer' => $offer->fresh(),
            ];
        });

        SendHiringWorkflowEmail::dispatch(
            (int) $company->id,
            (int) $result['email_log']->id,
            (int) $result['application']->id,
            (int) $result['approval']->id
        );

        $freshApproval = $result['approval']->fresh();

        return [
            'approval_id' => $freshApproval->id,
            'offer_letter_status' => $freshApproval->offer_letter_email_status === 'sent' ? 'sent' : 'queued',
            'offer_letter_email_status' => $freshApproval->offer_letter_email_status,
            'offer_letter_sent_at' => $freshApproval->offer_letter_sent_at?->toIso8601String(),
            'offer_letter_reference' => $freshApproval->offer_letter_reference,
            'candidate_offer_letter_id' => $result['offer']->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getCaseDetails(Company $company, User $user, int $caseId): array
    {
        $company->makeCurrent();

        $case = $this->baseQuery($company, $user)
            ->where('bgv_cases.id', $caseId)
            ->with([
                'submission.documents',
                'submission.hiringApproval',
                'application:id,first_name,last_name,email,phone,job_id',
                'checks',
                'statusHistories',
            ])
            ->firstOrFail();

        $application = $case->application;
        $submission = $case->submission;
        $approval = $submission->hiringApproval;
        $documents = $submission->documents;
        $timezone = $this->companyTimezone();
        $offerEligibility = $approval
            ? $this->evaluateOfferLetterEligibility($approval, $case->status, $timezone)
            : ['status' => 'not_eligible'];
        $offerLetter = $approval
            ? $this->candidateOfferLetterService
                ->latestForApprovals($company, [(int) $approval->id])
                ->first()
            : null;

        $reviewerIds = $documents
            ->flatMap(fn (CandidateLoiDocument $document): array => [
                $document->reviewed_by,
                $document->verified_by,
            ])
            ->filter()
            ->unique()
            ->values();
        $reviewerNames = $reviewerIds->isEmpty()
            ? collect()
            : User::query()->whereKey($reviewerIds)->pluck('name', 'id');

        return [
            'case' => [
                'id' => $case->id,
                'status' => $case->status,
                'started_at' => $case->started_at?->toIso8601String(),
                'approved_at' => $case->approved_at?->toIso8601String(),
                'rejected_at' => $case->rejected_at?->toIso8601String(),
                'created_at' => $case->created_at?->toIso8601String(),
            ],
            'checks' => $case->checks
                ->whereIn('category', BgvCheck::REQUIRED_CATEGORIES)
                ->map(fn (BgvCheck $check): array => [
                    'id' => $check->id,
                    'category' => $check->category,
                    'status' => $check->status,
                    'is_mandatory' => $check->is_mandatory,
                    'updated_at' => $check->updated_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'status_history' => $case->statusHistories
                ->map(fn (BgvStatusHistory $history): array => [
                    'id' => $history->id,
                    'type' => $history->verification_category === 'document_request'
                        ? 'document_request'
                        : ($history->bgv_check_id ? 'check' : 'case'),
                    'verification_category' => $history->verification_category,
                    'old_status' => $history->old_status,
                    'new_status' => $history->new_status,
                    'remarks' => $history->remarks,
                    'reviewer_name' => $history->reviewer_name,
                    'created_at' => $history->created_at?->toIso8601String(),
                    'exception_approved_by_name' => $history->exception_approved_by_name,
                    'exception_approved_at' => $history->exception_approved_at?->toIso8601String(),
                    'exception_remarks' => $history->exception_remarks,
                ])
                ->values()
                ->all(),
            'reviewer_name' => $user->name,
            'permissions' => [
                'can_update_status' => $this->canUpdateCaseStatus($company, $user),
                'can_request_senior_hr_permission' => $this->canRequestSeniorHrPermission($company, $user),
                'can_manage_offer_letters' => in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true),
                'is_senior_hr' => $this->isSeniorHrUser($company, $user),
                'is_admin' => $this->isAdminUser($user),
                'can_approve_exception' => $this->isAdminUser($user),
            ],
            'application' => [
                'id' => $application->id,
                'full_name' => $application->full_name,
                'email' => $application->email,
                'phone' => $application->phone,
            ],
            'loi' => [
                'submission_id' => $submission->id,
                'sent_at' => $approval?->loi_sent_at?->toIso8601String(),
                'approval_id' => $approval?->id,
                'document_submission_status' => $submission->status,
                'submitted_at' => $submission->submitted_at?->toIso8601String(),
                'offer_letter_status' => $offerEligibility['status'],
                'employment_type' => $application
                    ? $this->candidateOfferLetterService->employmentTypeForApplication($application)
                    : null,
                'experience_years' => $application?->total_experience_years,
                'approved_ctc' => $approval?->approved_ctc,
                'approved_joining_date' => $approval?->approved_joining_date?->format('Y-m-d'),
                'stipend_amount' => $approval?->stipend_amount,
                'stipend_period' => $approval?->stipend_period,
                'internship_duration' => $approval?->internship_duration,
                'offer_letter_email_status' => $offerLetter?->email_status ?? $approval?->offer_letter_email_status,
                'offer_letter_sent_at' => ($offerLetter?->sent_at ?? $approval?->offer_letter_sent_at)
                    ?->copy()
                    ->timezone($timezone)
                    ->toIso8601String(),
                'offer_letter_error' => $approval?->offer_letter_error,
                'candidate_offer_letter_id' => $offerLetter?->id,
                'offer_letter_reference' => $offerLetter?->reference ?? $approval?->offer_letter_reference,
                'offer_letter_type' => $offerLetter?->offer_type,
                'offer_letter_template_version' => $offerLetter?->template_version,
                'offer_letter_response_status' => $offerLetter?->status,
                'offer_letter_has_pdf' => filled($offerLetter?->pdf_path),
                'offer_letter_response_expires_at' => $offerLetter?->response_expires_at?->copy()->timezone($timezone)->toIso8601String(),
                'offer_letter_responded_at' => $offerLetter?->responded_at?->copy()->timezone($timezone)->toIso8601String(),
                'offer_letter_response_remarks' => $offerLetter?->response_remarks,
                'bank_statement' => [
                    'pdf_password' => $submission->bank_statement_pdf_password,
                ],
                'identity_verification' => [
                    'status' => $submission->identity_verification_status,
                    'submitted_name' => $submission->aadhaar_name,
                    'aadhaar_last_four' => $submission->aadhaar_last_four,
                    'ocr_status' => $submission->aadhaar_ocr_status,
                    'pan_name' => $submission->pan_name,
                    'pan_number' => $submission->pan_number,
                    'pan_ocr_status' => $submission->pan_ocr_status,
                ],
            ],
            'candidate_documents' => $documents
                ->map(fn (CandidateLoiDocument $document): array => [
                    'id' => $document->id,
                    'document_type' => $document->document_type,
                    'statement_month' => $document->statement_month?->format('Y-m-d'),
                    'mime_type' => $document->mime_type,
                    'file_size' => $document->file_size,
                    'verification_status' => $document->verification_status,
                    'carefully_reviewed' => $document->carefully_reviewed,
                    'verified_at' => $document->verified_at?->toIso8601String(),
                    'reviewed_at' => $document->reviewed_at?->toIso8601String(),
                    'reviewer_name' => $reviewerNames->get($document->reviewed_by ?? $document->verified_by),
                    'remarks' => $document->verification_remarks,
                    'uploaded_at' => $document->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateCaseStatus(Company $company, User $user, int $caseId, array $data): array
    {
        $company->makeCurrent();
        abort_unless(
            $this->canUpdateCaseStatus($company, $user),
            403,
            'Only Senior HR or Admin can update BGV status.'
        );

        return DB::connection('tenant')->transaction(function () use ($company, $user, $caseId, $data): array {
            $case = $this->baseQuery($company, $user)
                ->where('bgv_cases.id', $caseId)
                ->with([
                    'application.branch',
                    'application.department',
                    'submission.hiringApproval',
                ])
                ->lockForUpdate()
                ->firstOrFail();

            if ($case->status === $data['status']) {
                throw ValidationException::withMessages([
                    'status' => 'Choose a new status different from the current status.',
                ]);
            }

            $exceptionRemarks = trim((string) ($data['exception_remarks'] ?? ''));
            $approveException = (bool) ($data['approve_exception'] ?? false);
            $hasIncompleteMandatoryChecks = false;

            if ($data['status'] === 'approved') {
                $checks = $case->checks()
                    ->whereIn('category', BgvCheck::REQUIRED_CATEGORIES)
                    ->get()
                    ->keyBy('category');

                foreach (BgvCheck::REQUIRED_CATEGORIES as $category) {
                    $check = $checks->get($category);
                    if (! $check || ! $check->is_mandatory || $check->status !== 'passed') {
                        $hasIncompleteMandatoryChecks = true;
                        break;
                    }
                }

                if ($hasIncompleteMandatoryChecks && ! $approveException) {
                    throw ValidationException::withMessages([
                        'approve_exception' => 'All mandatory verification checks must pass before approval, or an authorized exception must be recorded.',
                    ]);
                }

                if ($hasIncompleteMandatoryChecks && $approveException) {
                    abort_unless(
                        in_array($user->user_type, ['Admin', 'Super Admin'], true),
                        403,
                        'You are not authorized to approve a BGV exception.'
                    );

                    if ($exceptionRemarks === '') {
                        throw ValidationException::withMessages([
                            'exception_remarks' => 'Exception remarks are required when approving with incomplete checks.',
                        ]);
                    }
                } elseif ($approveException || $exceptionRemarks !== '') {
                    throw ValidationException::withMessages([
                        'approve_exception' => 'An exception can only be recorded when mandatory checks are incomplete.',
                    ]);
                }
            } elseif ($approveException || $exceptionRemarks !== '') {
                throw ValidationException::withMessages([
                    'approve_exception' => 'Exception details are only valid when approving the case.',
                ]);
            }

            $oldStatus = $case->status;
            $now = now();
            $case->status = $data['status'];
            $case->approved_at = $data['status'] === 'approved' ? $now : null;
            $case->rejected_at = $data['status'] === 'rejected' ? $now : null;
            if ($data['status'] === 'in_progress' && ! $case->started_at) {
                $case->started_at = $now;
            }
            $case->save();

            $history = BgvStatusHistory::on('tenant')->create([
                'bgv_case_id' => $case->id,
                'verification_category' => $data['verification_category'],
                'old_status' => $oldStatus,
                'new_status' => $case->status,
                'remarks' => trim($data['remarks']),
                'reviewer_id' => $user->id,
                'reviewer_name' => $user->name,
                'exception_approved_by' => $hasIncompleteMandatoryChecks ? $user->id : null,
                'exception_approved_by_name' => $hasIncompleteMandatoryChecks ? $user->name : null,
                'exception_approved_at' => $hasIncompleteMandatoryChecks ? $now : null,
                'exception_remarks' => $hasIncompleteMandatoryChecks ? $exceptionRemarks : null,
                'created_at' => $now,
            ]);

            $eventTypes = $case->status === 'rejected'
                ? ['bgv_rejected_outcome']
                : [];

            foreach ($eventTypes as $eventType) {
                $notificationContext = [
                    'candidate_name' => $case->application->full_name,
                    'application_code' => $case->application->application_code,
                    'bgv_case_id' => $case->id,
                    'bgv_status' => $case->status,
                    'reviewer_name' => $user->name,
                    'portal_url' => url("/company/hiring-process/bgv/{$case->id}?company_id={$company->id}"),
                ];

                $this->hiringWorkflowService->queueBgvNotification(
                    $company,
                    $case->application,
                    $case->submission->hiringApproval,
                    $eventType,
                    "bgv-case:{$case->id}:history:{$history->id}",
                    $notificationContext
                );
            }

            return [
                'id' => $case->id,
                'status' => $case->status,
                'started_at' => $case->started_at?->toIso8601String(),
                'approved_at' => $case->approved_at?->toIso8601String(),
                'rejected_at' => $case->rejected_at?->toIso8601String(),
            ];
        });
    }

    /**
     * @param  array{remarks: string}  $data
     * @return array<string, mixed>
     */
    public function requestSeniorHrPermission(
        Company $company,
        User $user,
        int $caseId,
        array $data
    ): array {
        $company->makeCurrent();
        abort_unless(
            $this->canRequestSeniorHrPermission($company, $user),
            403,
            'You are not authorized to request Senior HR permission.'
        );

        return DB::connection('tenant')->transaction(function () use ($company, $user, $caseId, $data): array {
            $case = $this->baseQuery($company, $user)
                ->where('bgv_cases.id', $caseId)
                ->with([
                    'application.branch',
                    'application.department',
                    'submission.hiringApproval',
                ])
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();
            $remarks = trim((string) ($data['remarks'] ?? ''));

            $history = BgvStatusHistory::on('tenant')->create([
                'bgv_case_id' => $case->id,
                'verification_category' => 'senior_hr_permission',
                'old_status' => $case->status,
                'new_status' => $case->status,
                'remarks' => $remarks,
                'reviewer_id' => $user->id,
                'reviewer_name' => $user->name,
                'created_at' => $now,
            ]);

            $this->hiringWorkflowService->queueBgvNotification(
                $company,
                $case->application,
                $case->submission->hiringApproval,
                'bgv_senior_hr_permission',
                "bgv-case:{$case->id}:senior-hr-permission:{$history->id}",
                [
                    'candidate_name' => $case->application->full_name,
                    'application_code' => $case->application->application_code,
                    'bgv_case_id' => $case->id,
                    'bgv_status' => $case->status,
                    'reviewer_name' => $user->name,
                    'remarks' => $remarks,
                    'portal_url' => url("/company/hiring-process/bgv/{$case->id}?company_id={$company->id}"),
                ]
            );

            return [
                'id' => $case->id,
                'status' => $case->status,
                'history_id' => $history->id,
            ];
        });
    }

    /**
     * @param  array{remarks: string, requested_documents?: list<string>}  $data
     * @return array<string, mixed>
     */
    public function requestCandidateDocuments(
        Company $company,
        User $user,
        int $caseId,
        array $data
    ): array {
        $company->makeCurrent();
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);

        return DB::connection('tenant')->transaction(function () use ($company, $user, $caseId, $data): array {
            $case = $this->baseQuery($company, $user)
                ->where('bgv_cases.id', $caseId)
                ->with([
                    'application.branch',
                    'application.department',
                    'submission.hiringApproval',
                ])
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $case->status === 'on_hold',
                409,
                'Additional documents can only be requested while the BGV case is On Hold.'
            );

            $submission = $case->submission;
            $approval = $submission->hiringApproval;
            $requestedDocuments = collect($data['requested_documents'] ?? [])
                ->map(fn (string $document): string => trim($document))
                ->filter()
                ->unique()
                ->values()
                ->all();
            $remarks = trim($data['remarks']);
            $historyRemarks = $remarks;

            if ($requestedDocuments !== []) {
                $historyRemarks .= "\n\nAdditional documents requested:\n- ".implode("\n- ", $requestedDocuments);
            }

            $deadlineDays = max(1, (int) ($approval->submission_deadline_days_snapshot ?: 7));
            $expiresAt = now()->addDays($deadlineDays);
            $rawUploadToken = Str::random(64);
            $approval->update([
                'document_upload_token_hash' => hash('sha256', $rawUploadToken),
                'document_upload_token_expires_at' => $expiresAt,
            ]);
            $submission->update([
                'status' => 'correction_requested',
                'correction_requested_at' => now(),
                'correction_requested_by' => $user->id,
                'correction_request_remarks' => $historyRemarks,
            ]);

            $uploadUrl = URL::temporarySignedRoute(
                'candidate-onboarding.show',
                $expiresAt,
                [
                    'company' => $company->id,
                    'approval' => $approval->id,
                    'token' => $rawUploadToken,
                ]
            );

            $history = BgvStatusHistory::on('tenant')->create([
                'bgv_case_id' => $case->id,
                'verification_category' => 'document_request',
                'old_status' => $case->status,
                'new_status' => $case->status,
                'remarks' => $historyRemarks,
                'reviewer_id' => $user->id,
                'reviewer_name' => $user->name,
                'created_at' => now(),
            ]);

            $this->hiringWorkflowService->queueBgvNotification(
                $company,
                $case->application,
                $approval,
                'additional_document_request',
                "bgv-case:{$case->id}:history:{$history->id}",
                [
                    'candidate_name' => $case->application->full_name,
                    'application_code' => $case->application->application_code,
                    'bgv_case_id' => $case->id,
                    'remarks' => $remarks,
                    'requested_documents' => $requestedDocuments,
                    'upload_url_encrypted' => Crypt::encryptString($uploadUrl),
                    'submission_deadline' => $expiresAt->toIso8601String(),
                ]
            );

            return [
                'case_id' => $case->id,
                'submission_status' => $submission->status,
                'correction_requested_at' => $submission->correction_requested_at?->toIso8601String(),
                'history_id' => $history->id,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateCheckStatus(
        Company $company,
        User $user,
        int $caseId,
        int $checkId,
        array $data
    ): array {
        $company->makeCurrent();

        return DB::connection('tenant')->transaction(function () use ($company, $user, $caseId, $checkId, $data): array {
            $case = $this->baseQuery($company, $user)
                ->where('bgv_cases.id', $caseId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $case->status === 'in_progress',
                409,
                'Move the BGV case to In Progress before updating verification checks.'
            );

            $check = $case->checks()
                ->whereKey($checkId)
                ->whereIn('category', BgvCheck::REQUIRED_CATEGORIES)
                ->lockForUpdate()
                ->firstOrFail();

            if ($check->status === $data['status']) {
                throw ValidationException::withMessages([
                    'status' => 'Choose a new check status different from the current status.',
                ]);
            }

            $oldStatus = $check->status;
            $check->status = $data['status'];
            $check->save();

            BgvStatusHistory::on('tenant')->create([
                'bgv_case_id' => $case->id,
                'bgv_check_id' => $check->id,
                'verification_category' => $check->category,
                'old_status' => $oldStatus,
                'new_status' => $check->status,
                'remarks' => trim($data['remarks']),
                'reviewer_id' => $user->id,
                'reviewer_name' => $user->name,
                'created_at' => now(),
            ]);

            return [
                'id' => $check->id,
                'category' => $check->category,
                'status' => $check->status,
                'is_mandatory' => $check->is_mandatory,
                'updated_at' => $check->updated_at?->toIso8601String(),
            ];
        });
    }

    /**
     * @param  array{status: string, remarks: string, carefully_reviewed?: bool}  $data
     * @return array<string, mixed>
     */
    public function reviewCandidateDocument(
        Company $company,
        User $user,
        int $caseId,
        int $documentId,
        array $data
    ): array {
        $company->makeCurrent();

        return DB::connection('tenant')->transaction(function () use ($company, $user, $caseId, $documentId, $data): array {
            $case = $this->baseQuery($company, $user)
                ->where('bgv_cases.id', $caseId)
                ->lockForUpdate()
                ->firstOrFail();

            $document = CandidateLoiDocument::on('tenant')
                ->where('candidate_loi_submission_id', $case->candidate_loi_submission_id)
                ->whereKey($documentId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $document->document_type !== 'identity_verification',
                409,
                'Use the identity review workflow for Aadhaar documents.'
            );
            abort_unless(
                $document->verification_status === 'pending'
                    && $document->reviewed_by === null
                    && $document->reviewed_at === null,
                409,
                'This candidate document has already been reviewed.'
            );
            $isBankStatement = str_starts_with($document->document_type, 'bank_statement');
            $requiresCarefulReview = $isBankStatement || $document->document_type === 'pan_card';

            if ($requiresCarefulReview && ! ($data['carefully_reviewed'] ?? false)) {
                throw ValidationException::withMessages([
                    'carefully_reviewed' => [
                        $isBankStatement
                            ? 'Confirm that you carefully reviewed the bank statement.'
                            : 'Confirm that you carefully reviewed the PAN document and its details.',
                    ],
                ]);
            }
            abort_unless(
                Storage::disk('local')->exists($document->file_path),
                404,
                'Candidate document file not found.'
            );

            $reviewedAt = now();
            $document->update([
                'verification_status' => $data['status'],
                'carefully_reviewed' => $requiresCarefulReview
                    ? (bool) ($data['carefully_reviewed'] ?? false)
                    : null,
                'verified_by' => $data['status'] === 'verified' ? $user->id : null,
                'verified_at' => $data['status'] === 'verified' ? $reviewedAt : null,
                'verification_remarks' => trim($data['remarks']),
                'reviewed_by' => $user->id,
                'reviewed_at' => $reviewedAt,
            ]);

            return [
                'id' => $document->id,
                'document_type' => $document->document_type,
                'verification_status' => $document->verification_status,
                'carefully_reviewed' => $document->carefully_reviewed,
                'verified_at' => $document->verified_at?->toIso8601String(),
                'reviewed_at' => $document->reviewed_at?->toIso8601String(),
                'reviewer_name' => $user->name,
                'remarks' => $document->verification_remarks,
            ];
        });
    }

    private function baseQuery(Company $company, User $user): Builder
    {
        $query = BgvCase::on('tenant')
            ->where('bgv_cases.company_id', $company->id)
            ->whereHas('submission', function (Builder $submissionQuery) use ($company): void {
                $submissionQuery
                    ->where('company_id', $company->id)
                    ->whereColumn('candidate_loi_submissions.application_id', 'bgv_cases.application_id')
                    ->whereColumn('candidate_loi_submissions.branch_id', 'bgv_cases.branch_id')
                    ->whereNotNull('submitted_at')
                    ->whereHas('hiringApproval', function (Builder $approvalQuery) use ($company): void {
                        $approvalQuery
                            ->where('company_id', $company->id)
                            ->where('status', 'approved')
                            ->whereNotNull('loi_sent_at')
                            ->whereColumn('hiring_approvals.application_id', 'candidate_loi_submissions.application_id')
                            ->whereColumn('hiring_approvals.branch_id', 'candidate_loi_submissions.branch_id');
                    });
            })
            ->whereHas('application', function (Builder $applicationQuery) use ($company): void {
                $applicationQuery
                    ->where('company_id', $company->id)
                    ->whereColumn('job_applications.branch_id', 'bgv_cases.branch_id');
            });

        if ($user->user_type === 'Sub Admin') {
            $query->whereIn('bgv_cases.branch_id', DB::connection('tenant')
                ->table('branch_user_access')
                ->where('company_id', $company->id)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->select('branch_id'));
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function queueQuery(Company $company, User $user): Builder
    {
        $query = HiringApproval::on('tenant')
            ->where('hiring_approvals.company_id', $company->id)
            ->where('hiring_approvals.status', 'approved')
            ->whereNotNull('hiring_approvals.loi_sent_at')
            ->whereHas('application', function (Builder $applicationQuery) use ($company): void {
                $applicationQuery
                    ->where('company_id', $company->id)
                    ->whereColumn('job_applications.branch_id', 'hiring_approvals.branch_id');
            });

        if ($user->user_type === 'Sub Admin') {
            $query->whereIn('hiring_approvals.branch_id', DB::connection('tenant')
                ->table('branch_user_access')
                ->where('company_id', $company->id)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->select('branch_id'));
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyQueueFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['branch_id'])) {
            $query->where('hiring_approvals.branch_id', $filters['branch_id']);
        }

        if (! empty($filters['department_id'])) {
            $query->whereHas('application', fn (Builder $applicationQuery) => $applicationQuery
                ->where('department_id', $filters['department_id']));
        }

        if (! empty($filters['designation_id'])) {
            $query->whereHas('application', fn (Builder $applicationQuery) => $applicationQuery
                ->where('designation_id', $filters['designation_id']));
        }

        if (! empty($filters['candidate'])) {
            $terms = preg_split('/\s+/', trim($filters['candidate']), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($terms as $term) {
                $query->whereHas('application', function (Builder $applicationQuery) use ($term): void {
                    $applicationQuery->where(function (Builder $candidateQuery) use ($term): void {
                        $candidateQuery
                            ->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%")
                            ->orWhere('phone', 'like', "%{$term}%");
                    });
                });
            }
        }

        if (! empty($filters['application_code'])) {
            $query->whereHas('application', fn (Builder $applicationQuery) => $applicationQuery
                ->where('application_code', 'like', '%'.$filters['application_code'].'%'));
        }

        if (! empty($filters['bgv_status'])) {
            $query->whereRaw("COALESCE(bgv_cases.status, 'pending') = ?", [$filters['bgv_status']]);
        }

        if (! empty($filters['joining_date_from']) || ! empty($filters['joining_date_to'])) {
            $query->where(function (Builder $approvalQuery) use ($filters): void {
                if (! empty($filters['joining_date_from'])) {
                    $approvalQuery->whereDate('hiring_approvals.approved_joining_date', '>=', $filters['joining_date_from']);
                }

                if (! empty($filters['joining_date_to'])) {
                    $approvalQuery->whereDate('hiring_approvals.approved_joining_date', '<=', $filters['joining_date_to']);
                }
            });
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatQueueEntry(
        HiringApproval $approval,
        Company $company,
        string $timezone,
        ?CandidateOfferLetter $offerLetter
    ): array {
        $application = $approval->application;
        $submissionId = $approval->queue_submission_id;
        $submissionStatus = $approval->queue_submission_status;
        $submittedAt = $approval->queue_submission_submitted_at;
        $caseId = $approval->queue_case_id;
        $bgvStatus = $approval->queue_case_status ?? 'pending';

        $loiSentAt = $approval->loi_sent_at;
        $loiExpiresAt = $approval->document_upload_token_expires_at
            ?? $loiSentAt?->copy()->addHours(HiringApproval::CANDIDATE_LOI_UPLOAD_EXPIRY_HOURS);

        $hasSubmitted = $submissionId !== null
            && $submittedAt !== null
            && in_array($submissionStatus, ['received', 'submitted'], true);
        $isExpired = ! $hasSubmitted
            && $submissionStatus !== 'correction_requested'
            && ($submissionStatus === 'expired' || ($loiExpiresAt !== null && ! $loiExpiresAt->isFuture()));

        if ($hasSubmitted) {
            $documentStatus = 'received';
        } elseif ($submissionStatus === 'correction_requested') {
            $documentStatus = 'correction_requested';
        } elseif ($isExpired) {
            $documentStatus = 'expired';
        } else {
            $documentStatus = 'pending';
        }

        $remainingSeconds = (! $hasSubmitted && ! $isExpired && $loiExpiresAt !== null)
            ? max(0, (int) now()->diffInSeconds($loiExpiresAt, false))
            : 0;

        $eligibility = $this->evaluateOfferLetterEligibility($approval, $bgvStatus, $timezone);

        return [
            'id' => $caseId ? (int) $caseId : null,
            'approval_id' => $approval->id,
            'application_id' => $application?->id,
            'candidate_name' => $application?->full_name,
            'application_code' => $application?->application_code,
            'email' => $application?->email,
            'mobile' => $application?->phone,
            'company' => $company->name,
            'branch' => $application?->branch?->name,
            'department' => $application?->department?->name,
            'designation' => $application?->designation?->name,
            'hr_round' => $this->latestRound($application?->interviewSchedules ?? collect(), 'written'),
            'technical_round' => $this->latestRound($application?->interviewSchedules ?? collect(), 'technical'),
            'management_round' => $this->latestRound($application?->interviewSchedules ?? collect(), 'final'),
            'loi_status' => $approval->status,
            'loi_sent_at' => $loiSentAt?->toIso8601String(),
            'loi_expires_at' => $loiExpiresAt?->toIso8601String(),
            'loi_is_expired' => $isExpired,
            'loi_remaining_seconds' => $remainingSeconds,
            'can_resend_loi' => $isExpired,
            'approved_salary' => $approval->approved_ctc ?? $approval->proposed_ctc,
            'joining_date' => $eligibility['joining_date'],
            'days_remaining' => $eligibility['days_remaining'],
            'document_submission_status' => $documentStatus,
            'document_submitted_at' => $submittedAt ? Carbon::parse($submittedAt)->toIso8601String() : null,
            'document_received_at' => $hasSubmitted ? Carbon::parse($submittedAt)->toIso8601String() : null,
            'bgv_status' => $bgvStatus,
            'offer_letter_status' => $eligibility['status'],
            'offer_letter_eligible' => $eligibility['eligible'],
            'offer_send_days_left' => $eligibility['send_days_left'],
            'offer_letter_sent_at' => ($offerLetter?->sent_at ?? $approval->offer_letter_sent_at)
                ?->copy()
                ->timezone($timezone)
                ->toIso8601String(),
            'offer_letter_email_status' => $approval->offer_letter_email_status,
            'offer_letter_reference' => $approval->offer_letter_reference,
            'offer_letter_error' => $approval->offer_letter_error,
            'employment_type' => $application
                ? $this->candidateOfferLetterService->employmentTypeForApplication($application)
                : null,
            'stipend_amount' => $approval->stipend_amount,
            'stipend_period' => $approval->stipend_period,
            'internship_duration' => $approval->internship_duration,
            'reporting_manager' => $approval->reporting_manager,
            'candidate_offer_letter_id' => $offerLetter?->id,
            'offer_letter_type' => $offerLetter?->offer_type,
            'offer_letter_response_status' => $offerLetter?->status,
            'offer_letter_template_version' => $offerLetter?->template_version,
            'offer_letter_response_expires_at' => $offerLetter?->response_expires_at?->copy()->timezone($timezone)->toIso8601String(),
            'offer_letter_responded_at' => $offerLetter?->responded_at?->copy()->timezone($timezone)->toIso8601String(),
            'offer_letter_response_remarks' => $offerLetter?->response_remarks,
        ];
    }

    /**
     * @param  Collection<int, HiringApproval>  $approvals
     */
    private function markExpiredUnsubmittedSubmissions(Collection $approvals): void
    {
        $expiredApprovals = $approvals->filter(function (HiringApproval $approval): bool {
            $submissionId = $approval->queue_submission_id;
            $submissionStatus = $approval->queue_submission_status;
            $submittedAt = $approval->queue_submission_submitted_at;
            $expiresAt = $approval->document_upload_token_expires_at;

            return $submissionId !== null
                && $submittedAt === null
                && $submissionStatus === 'pending'
                && $expiresAt !== null
                && ! $expiresAt->isFuture();
        });

        if ($expiredApprovals->isEmpty()) {
            return;
        }

        foreach ($expiredApprovals as $approval) {
            $expiredAt = $approval->document_upload_token_expires_at ?? now();

            $updated = CandidateLoiSubmission::on('tenant')
                ->whereKey($approval->queue_submission_id)
                ->where('status', 'pending')
                ->whereNull('submitted_at')
                ->update([
                    'status' => 'expired',
                    'expired_at' => $expiredAt,
                ]);

            if ($updated > 0 && Schema::connection('tenant')->hasTable('interview_round_history')) {
                $approval->queue_submission_status = 'expired';
                $approval->queue_submission_expired_at = $expiredAt->toDateTimeString();

                InterviewRoundHistory::on('tenant')->create([
                    'application_id' => $approval->application_id,
                    'interview_schedule_id' => null,
                    'company_id' => $approval->company_id,
                    'branch_id' => $approval->branch_id,
                    'action' => 'loi_form_expired',
                    'old_stage' => 'loi_pending',
                    'new_stage' => 'loi_expired',
                    'old_value' => ['document_status' => 'pending'],
                    'new_value' => [
                        'document_status' => 'expired',
                        'expired_at' => $expiredAt->toIso8601String(),
                    ],
                    'remarks' => 'Candidate LOI document upload link expired after 48 hours without submission.',
                    'performed_by' => null,
                    'created_at' => now(),
                ]);
            } elseif ($updated > 0) {
                $approval->queue_submission_status = 'expired';
                $approval->queue_submission_expired_at = $expiredAt->toDateTimeString();
            }
        }
    }

    /**
     * @return array{joining_date: ?string, days_remaining: ?int, eligible: bool, status: string, send_days_left: ?int}
     */
    private function evaluateOfferLetterEligibility(
        HiringApproval $approval,
        string $bgvStatus,
        string $timezone
    ): array {
        $joiningDate = $approval->approved_joining_date;
        $joiningDateString = $joiningDate?->format('Y-m-d');
        $daysRemaining = null;

        if ($joiningDateString !== null) {
            $today = Carbon::now($timezone)->startOfDay();
            $joiningDay = Carbon::createFromFormat('Y-m-d', $joiningDateString, $timezone)->startOfDay();
            $daysRemaining = (int) $today->diffInDays($joiningDay, false);
        }

        $minSendDaysRemaining = HiringApproval::OFFER_LETTER_WINDOW_DAYS - HiringApproval::OFFER_LETTER_SEND_WINDOW_DAYS + 1;

        $eligible = $bgvStatus === 'approved'
            && $daysRemaining !== null
            && $daysRemaining >= $minSendDaysRemaining
            && $daysRemaining <= HiringApproval::OFFER_LETTER_WINDOW_DAYS;

        $sendDaysLeft = $eligible
            ? ($daysRemaining - $minSendDaysRemaining + 1)
            : null;

        $emailStatus = $approval->offer_letter_email_status;

        if ($emailStatus === 'sent' && $approval->offer_letter_sent_at !== null) {
            $status = 'sent';
        } elseif ($emailStatus === 'failed') {
            $status = 'failed';
        } elseif (in_array($emailStatus, ['queued', 'sending'], true)) {
            $status = 'queued';
        } elseif ($bgvStatus === 'approved' && $daysRemaining !== null && $daysRemaining < $minSendDaysRemaining) {
            $status = 'overdue';
        } elseif ($eligible) {
            $status = 'eligible';
        } else {
            $status = 'not_eligible';
        }

        return [
            'joining_date' => $joiningDateString,
            'days_remaining' => $daysRemaining,
            'eligible' => $eligible,
            'status' => $status,
            'send_days_left' => $sendDaysLeft,
        ];
    }

    private function isAdminUser(User $user): bool
    {
        return in_array($user->user_type, ['Admin', 'Super Admin'], true);
    }

    private function isSeniorHrUser(Company $company, User $user): bool
    {
        if ($this->isAdminUser($user)) {
            return false;
        }

        $accessRole = DB::connection('landlord')
            ->table('company_user_access')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->value('role');

        $haystack = strtolower(trim(($accessRole ?? '').' '.($user->user_type ?? '').' '.($user->name ?? '').' '.($user->email ?? '')));

        return str_contains($haystack, 'senior');
    }

    private function canUpdateCaseStatus(Company $company, User $user): bool
    {
        return $this->isAdminUser($user) || $this->isSeniorHrUser($company, $user);
    }

    private function canRequestSeniorHrPermission(Company $company, User $user): bool
    {
        return $this->isAdminUser($user) || ! $this->isSeniorHrUser($company, $user);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function offerResponseUrls(Company $company, string $token): array
    {
        return [
            route('candidate-offer-letter.response.show', [
                'company' => $company->id,
                'token' => $token,
                'decision' => 'accepted',
            ]),
            route('candidate-offer-letter.response.show', [
                'company' => $company->id,
                'token' => $token,
                'decision' => 'declined',
            ]),
        ];
    }

    private function companyTimezone(): string
    {
        try {
            $landlordConnection = config('multitenancy.landlord_database_connection_name', 'landlord');
            if (Schema::connection($landlordConnection)->hasTable('date_time_settings')) {
                $timezone = DateTimeSetting::on($landlordConnection)->value('timezone');
                if (is_string($timezone) && $timezone !== '') {
                    return $timezone;
                }
            }
        } catch (Throwable) {
            // Fall back to application timezone when landlord settings table is unavailable.
        }

        return (string) config('app.timezone', 'Asia/Kolkata');
    }

    /**
     * @param  Collection<int, InterviewSchedule>  $schedules
     * @return array{status: string, score: mixed}
     */
    private function latestRound(Collection $schedules, string $roundType): array
    {
        $schedule = $schedules->first(fn ($schedule): bool => $schedule->round_type === $roundType);

        return [
            'status' => $schedule?->round_status ?? $schedule?->status ?? 'not_scheduled',
            'score' => $schedule?->latestEvaluation?->score,
        ];
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function companyOptions(User $user): array
    {
        $companies = Company::query()->where('status', 'active');

        if ($user->user_type !== 'Super Admin') {
            $companies->whereIn('id', $user->companies()
                ->where('companies.status', 'active')
                ->wherePivot('status', 'active')
                ->select('companies.id'));
        }

        return $companies->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Company $company): array => [
                'id' => (int) $company->id,
                'name' => $company->name,
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function branchOptions(Company $company, User $user): array
    {
        $branches = Branch::on('tenant')->where('company_id', $company->id);

        if ($user->user_type === 'Sub Admin') {
            $branches->whereIn('id', DB::connection('tenant')
                ->table('branch_user_access')
                ->where('company_id', $company->id)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->select('branch_id'));
        }

        return $branches->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Branch $branch): array => [
                'id' => (int) $branch->id,
                'name' => $branch->name,
            ])
            ->all();
    }
}
