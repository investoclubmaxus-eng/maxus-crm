<?php

namespace App\Services\CompanyRealEstate;

use App\Jobs\SendHiringWorkflowEmail;
use App\Models\Company;
use App\Models\HiringApproval;
use App\Models\HiringWorkflowEmailLog;
use App\Models\InterviewEvaluation;
use App\Models\InterviewEvaluationAnswer;
use App\Models\InterviewEvaluationRound;
use App\Models\InterviewRoundHistory;
use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use App\Models\JobApplicationDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class HiringWorkflowService
{
    private const QUESTION_POINTS = [
        'hr' => [1 => 1.4, 2 => 1.7, 3 => 2.0],
        'technical' => [1 => 1.3, 2 => 1.5, 3 => 2.0],
    ];

    private const DEFAULT_DOCUMENTS = [
        'Aadhaar Card',
        'PAN Card',
        'Bank Account Details (Account Number and IFSC)',
    ];

    public function __construct(
        private InterviewScheduleService $interviewScheduleService
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getManagementEvaluation(
        Company $company,
        int $scheduleId,
        ?User $user = null,
        ?int $expectedAttempt = null
    ): array {
        $company->makeCurrent();

        $schedule = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->where('round_type', 'final')
            ->with(['application.branch', 'application.department', 'application.designation'])
            ->findOrFail($scheduleId);

        if ($expectedAttempt !== null && (int) $schedule->attempt_number !== $expectedAttempt) {
            abort(403, 'This Management evaluation link was replaced by a newer schedule.');
        }

        if ($user) {
            $this->interviewScheduleService->assertBranchAccess($company, (int) $schedule->branch_id, $user->id);
            $this->assertManagementEvaluator($schedule, $user);
        }

        $this->interviewScheduleService->assertScheduleNotExpired($schedule);
        $this->assertManagementScheduleStarted($schedule);

        $application = $schedule->application;
        if (! $application || (int) $application->company_id !== (int) $company->id) {
            abort(404);
        }

        $report = $this->buildEvaluationReport($company, $application);
        $management = $report['management'];
        $eligible = $this->managementPrerequisitesMet($application->id, ['pass', 'on_hold']);

        return [
            'schedule' => [
                'id' => $schedule->id,
                'interview_code' => $schedule->interview_code,
                'scheduled_at' => $schedule->scheduled_at?->toIso8601String(),
                'expires_at' => $schedule->expires_at?->toIso8601String(),
                'interviewer_name' => $schedule->interviewer_name,
            ],
            'candidate' => $report['candidate'],
            'hr_evaluation' => $report['hr'],
            'technical_evaluation' => $report['technical'],
            'management_evaluation' => $management,
            'can_submit' => $eligible
                && empty($management['submitted_at'])
                && $application->application_status !== 'rejected'
                && ! $schedule->is_expired,
            'eligibility_message' => $eligible
                ? null
                : 'HR Round 1 must be passed and Technical Round 2 must be passed or On Hold before Management Round 3 can be evaluated.',
        ];
    }

    /**
     * @param  array{
     *     decision: string,
     *     remarks: string,
     *     candidate_suitability?: ?string,
     *     strengths?: ?string,
     *     concerns?: ?string,
     *     salary_recommendation?: ?string
     * }  $data
     * @return array<string, mixed>
     */
    public function submitManagementEvaluation(
        Company $company,
        int $scheduleId,
        array $data,
        ?User $user = null,
        ?int $expectedAttempt = null
    ): array {
        $company->makeCurrent();

        $schedule = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->where('round_type', 'final')
            ->with(['application', 'interviewer'])
            ->findOrFail($scheduleId);

        if ($expectedAttempt !== null && (int) $schedule->attempt_number !== $expectedAttempt) {
            abort(403, 'This Management evaluation link was replaced by a newer schedule.');
        }

        if ($user) {
            $this->interviewScheduleService->assertBranchAccess($company, (int) $schedule->branch_id, $user->id);
            $this->assertManagementEvaluator($schedule, $user);
        }

        $this->interviewScheduleService->assertScheduleNotExpired($schedule);
        $this->assertManagementScheduleStarted($schedule);

        $application = $schedule->application;
        if (! $application || (int) $application->company_id !== (int) $company->id) {
            abort(404);
        }

        if (! $this->managementPrerequisitesMet($application->id, ['pass', 'on_hold'])) {
            throw ValidationException::withMessages([
                'decision' => ['HR Round 1 must be passed and Technical Round 2 must be passed or On Hold before Management Round 3 can be evaluated.'],
            ]);
        }

        if ($application->application_status === 'rejected') {
            throw ValidationException::withMessages([
                'decision' => ['A rejected candidate cannot progress to Management Round 3.'],
            ]);
        }

        $decision = $data['decision'];
        $evaluationResult = $decision === 'reject' ? 'fail' : $decision;
        $scheduleStatus = $decision === 'reject' ? 'reject' : $decision;

        $evaluation = DB::connection('tenant')->transaction(function () use (
            $company,
            $schedule,
            $application,
            $data,
            $decision,
            $evaluationResult,
            $scheduleStatus,
            $user,
            $expectedAttempt
        ): InterviewEvaluation {
            $lockedSchedule = InterviewSchedule::on('tenant')
                ->where('company_id', $company->id)
                ->where('round_type', 'final')
                ->with('interviewer')
                ->lockForUpdate()
                ->findOrFail($schedule->id);

            if ($expectedAttempt !== null && (int) $lockedSchedule->attempt_number !== $expectedAttempt) {
                abort(403, 'This Management evaluation link was replaced by a newer schedule.');
            }

            if ($user) {
                $this->interviewScheduleService->assertBranchAccess($company, (int) $lockedSchedule->branch_id, $user->id);
                $this->assertManagementEvaluator($lockedSchedule, $user);
            }

            $this->interviewScheduleService->assertScheduleNotExpired($lockedSchedule);
            $this->assertManagementScheduleStarted($lockedSchedule);

            $evaluatorId = $user?->id ?? $lockedSchedule->interviewer_id;
            $evaluatorName = $user?->name
                ?? $lockedSchedule->interviewer_name
                ?? $lockedSchedule->interviewer?->name
                ?? 'Assigned Management Interviewer';

            $lockedApplication = JobApplication::on('tenant')
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->findOrFail($application->id);

            $evaluation = InterviewEvaluation::on('tenant')
                ->where('interview_schedule_id', $lockedSchedule->id)
                ->lockForUpdate()
                ->first();

            $managementRound = $evaluation
                ? InterviewEvaluationRound::on('tenant')
                    ->where('interview_evaluation_id', $evaluation->id)
                    ->where('round_type', 'management')
                    ->lockForUpdate()
                    ->first()
                : null;

            if ($managementRound?->submitted_at) {
                throw ValidationException::withMessages([
                    'decision' => ['This Management evaluation has already been submitted and cannot be changed.'],
                ]);
            }

            $evaluation ??= new InterviewEvaluation;
            $evaluation->fill([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $lockedApplication->id,
                'company_id' => $company->id,
                'branch_id' => $lockedSchedule->branch_id,
                'interviewer_id' => $evaluatorId,
                'score' => null,
                'result' => $evaluationResult,
                'feedback' => trim($data['remarks']),
                'evaluated_at' => now(),
            ]);
            $evaluation->save();

            InterviewEvaluationRound::on('tenant')->updateOrCreate(
                [
                    'interview_evaluation_id' => $evaluation->id,
                    'round_type' => 'management',
                ],
                [
                    'evaluator_id' => $evaluatorId,
                    'evaluator_name' => $evaluatorName,
                    'total_rating' => null,
                    'score' => null,
                    'status' => $evaluationResult,
                    'remarks' => trim($data['remarks']),
                    'candidate_suitability' => $data['candidate_suitability'] ?? null,
                    'strengths' => $data['strengths'] ?? null,
                    'concerns' => $data['concerns'] ?? null,
                    'salary_recommendation' => $data['salary_recommendation'] ?? null,
                    'submitted_at' => now(),
                ]
            );

            $lockedSchedule->update([
                'status' => 'completed',
                'round_status' => $decision === 'on_hold' ? 'pending' : $scheduleStatus,
            ]);

            $oldStage = $lockedApplication->current_stage;
            if ($decision === 'pass') {
                $lockedApplication->update([
                    'application_status' => 'interview',
                    'current_stage' => 'offer',
                    'updated_by' => $evaluatorId,
                ]);
            } elseif ($decision === 'on_hold') {
                $lockedApplication->update([
                    'application_status' => 'interview',
                    'current_stage' => 'interview',
                    'updated_by' => $evaluatorId,
                ]);
            } else {
                $lockedApplication->update([
                    'application_status' => 'rejected',
                    'current_stage' => 'rejected',
                    'rejection_reason' => trim($data['remarks']),
                    'updated_by' => $evaluatorId,
                ]);
            }

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $lockedApplication->id,
                'interview_schedule_id' => $lockedSchedule->id,
                'company_id' => $company->id,
                'branch_id' => $schedule->branch_id,
                'action' => 'management_evaluated',
                'old_stage' => $oldStage,
                'new_stage' => $lockedApplication->fresh()->current_stage,
                'old_value' => null,
                'new_value' => [
                    'decision' => $decision,
                    'evaluator_id' => $evaluatorId,
                    'evaluator_name' => $evaluatorName,
                    'remarks' => trim($data['remarks']),
                    'submitted_at' => now()->toIso8601String(),
                ],
                'remarks' => trim($data['remarks']),
                'performed_by' => $evaluatorId,
                'created_at' => now(),
            ]);

            return $evaluation;
        });

        $report = $this->buildEvaluationReport($company, $application->fresh());
        $notificationWarnings = [];
        $interviewerEmail = $schedule->interviewer_email ?: $schedule->interviewer?->email;

        if ($interviewerEmail) {
            $this->queueWorkflowEmails(
                $company,
                $application,
                null,
                'management_evaluation_summary',
                (string) $evaluation->id,
                [$interviewerEmail],
                ['decision' => $decision, 'report' => $report]
            );
        } else {
            $notificationWarnings[] = 'Management evaluation was saved, but the assigned interviewer has no email address.';
        }

        if ($decision === 'reject') {
            if ($application->email) {
                $this->queueWorkflowEmails(
                    $company,
                    $application,
                    null,
                    'management_rejection',
                    (string) $evaluation->id,
                    [$application->email],
                    [
                        'decision' => $decision,
                        'feedback' => trim($data['remarks']),
                    ]
                );
            } else {
                $notificationWarnings[] = 'Management rejection was saved, but the candidate has no email address.';
            }
        }

        return [
            'evaluation' => $evaluation->fresh(),
            'management_evaluation' => $report['management'],
            'decision' => $decision,
            'message' => 'Management Round 3 evaluation recorded successfully.',
            'notification_warning' => $notificationWarnings === [] ? null : implode(' ', $notificationWarnings),
        ];
    }

    /**
     * @param  array{
     *     proposed_ctc: numeric-string|int|float,
     *     proposed_joining_date: string,
     *     compensation_details?: ?string,
     *     request_remarks?: ?string
     * }  $data
     * @return array<string, mixed>
     */
    public function createLoiPermission(
        Company $company,
        int $applicationId,
        array $data,
        User $user
    ): array {
        $company->makeCurrent();
        $this->assertLoiRequester($company, $applicationId, $user);

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->with(['branch', 'department', 'designation'])
            ->findOrFail($applicationId);

        $this->assertLoiEligible($application);
        $admins = $this->resolveCompanyAdminRecipients($company);
        if ($admins === []) {
            throw ValidationException::withMessages([
                'application_id' => ['No active Company Admin is configured to approve LOI permission requests.'],
            ]);
        }

        $rawToken = Str::random(64);
        $approval = DB::connection('tenant')->transaction(function () use (
            $company,
            $application,
            $data,
            $user,
            $rawToken
        ): HiringApproval {
            $lockedApplication = JobApplication::on('tenant')
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->findOrFail($application->id);

            $existingPending = HiringApproval::on('tenant')
                ->where('application_id', $lockedApplication->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            if ($existingPending && $existingPending->approval_token_expires_at?->isFuture()) {
                throw ValidationException::withMessages([
                    'application_id' => ['A pending LOI permission request already exists for this candidate.'],
                ]);
            }

            if ($existingPending) {
                $existingPending->update([
                    'status' => 'expired',
                    'pending_application_key' => null,
                    'approval_token' => null,
                    'approval_token_expires_at' => null,
                ]);
            }

            $latestApproval = HiringApproval::on('tenant')
                ->where('application_id', $lockedApplication->id)
                ->latest('id')
                ->first();

            if ($latestApproval?->status === 'approved' && ! $latestApproval->loi_sent_at) {
                throw ValidationException::withMessages([
                    'application_id' => ['An approved LOI permission already exists. Send the approved offer or request an authorized revision first.'],
                ]);
            }

            if ($latestApproval?->loi_sent_at) {
                throw ValidationException::withMessages([
                    'application_id' => ['An LOI has already been sent for this candidate. Duplicate offer requests are not allowed.'],
                ]);
            }

            $report = $this->buildEvaluationReport($company, $lockedApplication);
            $configuration = $this->onboardingConfiguration($lockedApplication);
            $managementRemarks = $report['management']['remarks'] ?? null;
            $references = $report['references'];

            $approval = HiringApproval::on('tenant')->create([
                'application_id' => $lockedApplication->id,
                'company_id' => $company->id,
                'branch_id' => $lockedApplication->branch_id,
                'designation_id' => $lockedApplication->designation_id,
                'department_id' => $lockedApplication->department_id,
                'proposed_ctc' => $data['proposed_ctc'],
                'currency' => 'INR',
                'proposed_joining_date' => $data['proposed_joining_date'],
                'employment_type' => null,
                'work_location' => $lockedApplication->branch?->name ?? $lockedApplication->current_location,
                'status' => 'pending',
                'approval_token' => hash('sha256', $rawToken),
                'approval_token_expires_at' => now()->addDays(7),
                'pending_application_key' => $lockedApplication->id,
                'requested_by' => $user->id,
                'requester_name' => $user->name,
                'requested_at' => now(),
                'management_remarks' => $managementRemarks,
                'request_remarks' => $data['request_remarks'] ?? null,
                'compensation_details' => $data['compensation_details'] ?? null,
                'evaluation_report_reference' => $references,
                'required_documents_snapshot' => $configuration['required_documents'],
                'department_instructions_snapshot' => $configuration['department_instructions'],
                'submission_deadline_days_snapshot' => $configuration['submission_deadline_days'],
                'hr_contact_email_snapshot' => $configuration['hr_contact_email'],
            ]);

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $lockedApplication->id,
                'interview_schedule_id' => null,
                'company_id' => $company->id,
                'branch_id' => $lockedApplication->branch_id,
                'action' => 'loi_permission_requested',
                'old_stage' => $lockedApplication->current_stage,
                'new_stage' => 'offer',
                'old_value' => null,
                'new_value' => [
                    'approval_id' => $approval->id,
                    'status' => 'pending',
                    'proposed_ctc' => $approval->proposed_ctc,
                    'proposed_joining_date' => $approval->proposed_joining_date?->format('Y-m-d'),
                    'requester_id' => $user->id,
                    'requester_name' => $user->name,
                ],
                'remarks' => $data['request_remarks'] ?? 'LOI permission requested.',
                'performed_by' => $user->id,
                'created_at' => now(),
            ]);

            return $approval;
        });

        $reviewUrl = rtrim((string) config('app.url'), '/')
            .'/hiring-approval/action?token='.urlencode($rawToken)
            .'&company_id='.$company->id;

        $report = $this->buildEvaluationReport($company, $application);
        $this->queueWorkflowEmails(
            $company,
            $application,
            $approval,
            'loi_permission_request',
            (string) $approval->id,
            $admins,
            [
                'review_url_encrypted' => Crypt::encryptString($reviewUrl),
                'report' => $report,
            ]
        );

        return [
            'approval' => $approval->fresh(),
            'message' => 'LOI permission request submitted to the Company Admin for approval.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getLoiApprovalForAdmin(Company $company, string $token): array
    {
        $company->makeCurrent();

        $approval = HiringApproval::on('tenant')
            ->with(['application.branch', 'application.department', 'application.designation'])
            ->where('approval_token', hash('sha256', $token))
            ->where('company_id', $company->id)
            ->where('status', 'pending')
            ->first();

        if (! $approval || ! $approval->approval_token_expires_at?->isFuture()) {
            throw ValidationException::withMessages([
                'token' => ['This LOI permission link is invalid or has expired.'],
            ]);
        }

        $report = $this->buildEvaluationReport($company, $approval->application);

        return [
            'approval' => $approval,
            'candidate' => $report['candidate'],
            'evaluation_report' => $report,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function respondLoiApproval(
        Company $company,
        string $token,
        string $action,
        ?string $remarks
    ): array {
        $company->makeCurrent();

        $result = DB::connection('tenant')->transaction(function () use ($company, $token, $action, $remarks): array {
            $approval = HiringApproval::on('tenant')
                ->where('approval_token', hash('sha256', $token))
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->first();

            if (! $approval || $approval->status !== 'pending') {
                throw ValidationException::withMessages([
                    'token' => ['This LOI permission request is no longer pending.'],
                ]);
            }

            if (! $approval->approval_token_expires_at?->isFuture()) {
                $approval->update([
                    'status' => 'expired',
                    'pending_application_key' => null,
                    'approval_token' => null,
                    'approval_token_expires_at' => null,
                ]);

                return [
                    'expired' => true,
                    'approval' => $approval->fresh(),
                    'application' => $approval->application,
                ];
            }

            $application = JobApplication::on('tenant')
                ->where('company_id', $company->id)
                ->findOrFail($approval->application_id);

            if ($action === 'approve') {
                if (! $approval->proposed_ctc || ! $approval->proposed_joining_date) {
                    throw ValidationException::withMessages([
                        'approval' => ['The proposed salary and joining date must be complete before approval.'],
                    ]);
                }

                $approval->update([
                    'status' => 'approved',
                    'approved_by' => null,
                    'approved_by_name' => 'Email link reviewer',
                    'approved_at' => now(),
                    'approved_ctc' => $approval->proposed_ctc,
                    'approved_joining_date' => $approval->proposed_joining_date,
                    'approval_remarks' => $remarks,
                    'remarks' => $remarks,
                    'pending_application_key' => null,
                    'approval_token' => null,
                    'approval_token_expires_at' => null,
                ]);
            } else {
                $approval->update([
                    'status' => 'rejected',
                    'rejected_by' => null,
                    'rejected_by_name' => 'Email link reviewer',
                    'rejected_at' => now(),
                    'rejection_remarks' => $remarks,
                    'remarks' => $remarks,
                    'pending_application_key' => null,
                    'approval_token' => null,
                    'approval_token_expires_at' => null,
                ]);
            }

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => null,
                'company_id' => $company->id,
                'branch_id' => $approval->branch_id,
                'action' => $action === 'approve' ? 'loi_permission_approved' : 'loi_permission_rejected',
                'old_stage' => $application->current_stage,
                'new_stage' => $application->current_stage,
                'old_value' => ['approval_status' => 'pending'],
                'new_value' => [
                    'approval_id' => $approval->id,
                    'approval_status' => $approval->status,
                    'admin_id' => null,
                    'admin_name' => 'Email link reviewer',
                    'remarks' => $remarks,
                    'approved_ctc' => $approval->approved_ctc,
                    'approved_joining_date' => $approval->approved_joining_date?->format('Y-m-d'),
                ],
                'remarks' => $remarks,
                'performed_by' => null,
                'created_at' => now(),
            ]);

            return [
                'expired' => false,
                'approval' => $approval->fresh(),
                'application' => $application,
            ];
        });

        if ($result['expired']) {
            return [
                'success' => false,
                'message' => 'This LOI permission link has expired. HR may submit a new request.',
                'status' => 'expired',
            ];
        }

        $approval = $result['approval'];
        $application = $result['application'];
        $requester = $approval->requested_by
            ? User::query()->find($approval->requested_by)
            : null;
        $recipients = $requester?->email
            ? [$requester->email]
            : $this->resolveHrRecipients($company, $application);

        if ($recipients !== []) {
            $this->queueWorkflowEmails(
                $company,
                $application,
                $approval,
                'loi_permission_'.$approval->status,
                (string) $approval->id,
                $recipients,
                ['decision' => $approval->status, 'remarks' => $remarks]
            );
        }

        return [
            'success' => true,
            'status' => $approval->status,
            'candidate_name' => $application->full_name,
            'message' => $approval->status === 'approved'
                ? 'LOI permission approved. HR may preview and send the approved offer.'
                : 'LOI permission rejected. The requester has been notified and may submit a revised request.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function previewFinalOffer(Company $company, int $applicationId, int $approvalId, User $user): array
    {
        $company->makeCurrent();
        $this->assertLoiRequester($company, $applicationId, $user);

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->with(['branch', 'department', 'designation'])
            ->findOrFail($applicationId);

        $this->assertLoiEligible($application);
        $this->interviewScheduleService->assertBranchAccess($company, (int) $application->branch_id, $user->id);

        $approval = HiringApproval::on('tenant')
            ->where('application_id', $application->id)
            ->where('company_id', $company->id)
            ->findOrFail($approvalId);

        if ($approval->status !== 'approved' || ! $approval->approved_ctc || ! $approval->approved_joining_date) {
            throw ValidationException::withMessages([
                'approval' => ['Only an approved LOI request with approved salary and joining date can be previewed.'],
            ]);
        }

        if (
            (float) $approval->approved_ctc !== (float) $approval->proposed_ctc
            || $approval->approved_joining_date->toDateString() !== $approval->proposed_joining_date?->toDateString()
        ) {
            throw ValidationException::withMessages([
                'approval' => ['The approved offer terms have changed. Submit a new permission request before sending the LOI.'],
            ]);
        }

        $configuration = $this->onboardingConfiguration($application);
        $requiredDocuments = $this->requiredOnboardingDocuments(
            is_array($approval->required_documents_snapshot)
                ? $approval->required_documents_snapshot
                : $configuration['required_documents']
        );
        $departmentInstructions = $approval->department_instructions_snapshot ?: $configuration['department_instructions'];
        $submissionDeadlineDays = (int) ($approval->submission_deadline_days_snapshot ?? $configuration['submission_deadline_days'] ?? 7);
        $hrContactEmail = $approval->hr_contact_email_snapshot ?: $configuration['hr_contact_email'];
        $companyLogoUrl = $this->resolveCompanyLogoUrl($company);
        $subject = "Employment Offer — {$application->designation?->name} at {$company->name}";

        $bodyHtml = view('emails.hiring.candidate-loi-document', [
            'application' => $application,
            'approval' => $approval,
            'companyName' => $company->name,
            'uploadUrl' => '#secure-document-upload-portal-preview',
            'requiredDocuments' => $requiredDocuments,
            'departmentInstructions' => $departmentInstructions,
            'submissionDeadlineDays' => $submissionDeadlineDays,
            'hrContactEmail' => $hrContactEmail,
            'companyLogoUrl' => $companyLogoUrl,
        ])->render();
        $renderedHtml = view('emails.superadmin.templates.base', [
            'fromName' => "{$company->name} Talent Acquisition",
            'subject' => $subject,
            'bodyHtml' => $bodyHtml,
        ])->render();

        return [
            'candidate' => [
                'id' => $application->id,
                'name' => $application->full_name,
                'email' => $application->email,
                'phone' => $application->phone,
                'designation' => $application->designation?->name,
                'department' => $application->department?->name,
                'branch' => $application->branch?->name ?? $approval->work_location,
            ],
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'logo_url' => $companyLogoUrl,
            ],
            'approval' => [
                'id' => $approval->id,
                'status' => $approval->status,
                'approved_ctc' => $approval->approved_ctc,
                'approved_joining_date' => $approval->approved_joining_date?->format('Y-m-d'),
                'currency' => $approval->currency ?: 'INR',
                'work_location' => $approval->work_location ?: $application->branch?->name,
                'compensation_details' => $approval->compensation_details,
                'approved_by_name' => $approval->approved_by_name,
                'approved_at' => $approval->approved_at?->toIso8601String(),
                'approval_remarks' => $approval->approval_remarks,
                'loi_sent_at' => $approval->loi_sent_at?->toIso8601String(),
            ],
            'offer' => [
                'subject' => $subject,
                'required_documents' => $requiredDocuments,
                'department_instructions' => $departmentInstructions,
                'submission_deadline_days' => $submissionDeadlineDays,
                'hr_contact_email' => $hrContactEmail,
                'rendered_html' => $renderedHtml,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sendFinalOffer(Company $company, int $applicationId, int $approvalId, User $user): array
    {
        $company->makeCurrent();
        $this->assertLoiRequester($company, $applicationId, $user);

        $emailLog = DB::connection('tenant')->transaction(function () use (
            $company,
            $applicationId,
            $approvalId,
            $user
        ): HiringWorkflowEmailLog {
            $application = JobApplication::on('tenant')
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->findOrFail($applicationId);

            $this->assertLoiEligible($application);
            $this->interviewScheduleService->assertBranchAccess($company, (int) $application->branch_id, $user->id);

            $approval = HiringApproval::on('tenant')
                ->where('application_id', $application->id)
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->findOrFail($approvalId);

            if ($approval->status !== 'approved' || ! $approval->approved_ctc || ! $approval->approved_joining_date) {
                throw ValidationException::withMessages([
                    'approval' => ['Only an approved LOI request with approved salary and joining date can generate an offer.'],
                ]);
            }

            if (
                (float) $approval->approved_ctc !== (float) $approval->proposed_ctc
                || $approval->approved_joining_date->toDateString() !== $approval->proposed_joining_date?->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'approval' => ['The approved offer terms have changed. Submit a new permission request before sending the LOI.'],
                ]);
            }

            if ($approval->loi_sent_at) {
                throw ValidationException::withMessages([
                    'approval' => ['The final LOI has already been sent for this approved request.'],
                ]);
            }

            if (! $application->email) {
                throw ValidationException::withMessages([
                    'candidate' => ['The candidate does not have an email address.'],
                ]);
            }

            $configuration = $this->onboardingConfiguration($application);
            $rawUploadToken = Str::random(64);
            $deadlineDays = $approval->submission_deadline_days_snapshot
                ?? $configuration['submission_deadline_days']
                ?? 7;
            $expiresAt = now()->addDays($deadlineDays);

            $approval->update([
                'document_upload_token_hash' => hash('sha256', $rawUploadToken),
                'document_upload_token_expires_at' => $expiresAt,
                'loi_send_requested_at' => now(),
                'loi_sent_by' => $user->id,
                'loi_sent_by_name' => $user->name,
                'loi_send_failed_at' => null,
                'loi_send_error' => null,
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

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => null,
                'company_id' => $company->id,
                'branch_id' => $application->branch_id,
                'action' => 'loi_send_requested',
                'old_stage' => $application->current_stage,
                'new_stage' => $application->current_stage,
                'old_value' => ['loi_sent_at' => null],
                'new_value' => [
                    'approval_id' => $approval->id,
                    'requested_by' => $user->id,
                    'requested_by_name' => $user->name,
                    'approved_ctc' => $approval->approved_ctc,
                    'approved_joining_date' => $approval->approved_joining_date?->format('Y-m-d'),
                ],
                'remarks' => 'Final LOI email queued for delivery.',
                'performed_by' => $user->id,
                'created_at' => now(),
            ]);

            $notificationKey = 'candidate_offer:'.$approval->id;
            $metadata = [
                'upload_url_encrypted' => Crypt::encryptString($uploadUrl),
                'required_documents' => $this->requiredOnboardingDocuments(
                    is_array($approval->required_documents_snapshot)
                        ? $approval->required_documents_snapshot
                        : $configuration['required_documents']
                ),
                'department_instructions' => $approval->department_instructions_snapshot
                    ?: $configuration['department_instructions'],
                'submission_deadline_days' => $deadlineDays,
                'hr_contact_email' => $approval->hr_contact_email_snapshot
                    ?: $configuration['hr_contact_email'],
                'sent_by' => $user->id,
                'sent_by_name' => $user->name,
            ];

            $emailLog = HiringWorkflowEmailLog::on('tenant')
                ->where('notification_key', $notificationKey)
                ->lockForUpdate()
                ->first();

            if ($emailLog?->status === 'sent') {
                throw ValidationException::withMessages([
                    'approval' => ['The final LOI has already been sent for this approved request.'],
                ]);
            }

            if ($emailLog && in_array($emailLog->status, ['queued', 'sending'], true)) {
                throw ValidationException::withMessages([
                    'approval' => ['The final LOI email is already queued or being sent.'],
                ]);
            }

            if ($emailLog) {
                $emailLog->update([
                    'status' => 'queued',
                    'queued_at' => now(),
                    'sent_at' => null,
                    'failed_at' => null,
                    'last_error' => null,
                    'metadata' => $metadata,
                ]);
            } else {
                $emailLog = $this->makeEmailLog(
                    $application,
                    $approval,
                    'candidate_offer',
                    $application->email,
                    $notificationKey,
                    $metadata
                );
            }

            return $emailLog;
        });

        $this->dispatchEmailJob($company, $emailLog);

        return [
            'success' => true,
            'status' => $emailLog->status,
            'message' => 'The approved employment offer has been queued for delivery to the candidate.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function candidateUploadContext(int $companyId, int $approvalId, string $token): array
    {
        $company = Company::query()->where('status', 'active')->findOrFail($companyId);
        $company->makeCurrent();

        $approval = HiringApproval::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($approvalId)
            ->where('document_upload_token_hash', hash('sha256', $token))
            ->where('status', 'approved')
            ->whereNotNull('loi_sent_at')
            ->firstOrFail();

        if (! $approval->document_upload_token_expires_at?->isFuture()) {
            abort(410, 'The candidate document upload link has expired.');
        }

        $application = JobApplication::on('tenant')
            ->with(['department', 'designation', 'branch', 'documents'])
            ->where('company_id', $company->id)
            ->findOrFail($approval->application_id);

        return [
            'company' => $company,
            'approval' => $approval,
            'application' => $application,
            'required_documents' => $this->requiredOnboardingDocuments(
                is_array($approval->required_documents_snapshot)
                    ? $approval->required_documents_snapshot
                    : self::DEFAULT_DOCUMENTS
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function storeCandidateDocument(array $context, string $documentType, UploadedFile $file): JobApplicationDocument
    {
        $requiredDocuments = $context['required_documents'];
        $documentLabel = collect($requiredDocuments)->first(
            fn (string $label): bool => Str::slug($label) === $documentType
        );

        if (! $documentLabel) {
            throw ValidationException::withMessages([
                'document_type' => ['Choose a document from the requested onboarding checklist.'],
            ]);
        }

        $application = $context['application'];
        $relativeDirectory = "candidate-onboarding/{$context['company']->id}/{$application->id}";
        $extension = strtolower($file->getClientOriginalExtension());
        $fileName = Str::uuid().'.'.$extension;
        $filePath = $file->storeAs($relativeDirectory, $fileName, 'local');
        if ($filePath === false) {
            throw new RuntimeException('Candidate document could not be stored securely.');
        }

        return JobApplicationDocument::on('tenant')->create([
            'job_application_id' => $application->id,
            'document_type' => Str::slug($documentLabel),
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'source_system' => 'candidate-onboarding',
            'verification_status' => 'pending',
        ]);
    }

    public function verifyCandidateDocument(
        Company $company,
        int $applicationId,
        int $documentId,
        string $status,
        ?string $remarks,
        User $user
    ): JobApplicationDocument {
        $company->makeCurrent();

        if (! in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true)) {
            abort(403);
        }

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->findOrFail($applicationId);
        $this->interviewScheduleService->assertBranchAccess($company, (int) $application->branch_id, $user->id);

        $document = JobApplicationDocument::on('tenant')
            ->where('job_application_id', $application->id)
            ->where('source_system', 'candidate-onboarding')
            ->findOrFail($documentId);

        $document->update([
            'verification_status' => $status,
            'verified_by' => $status === 'verified' ? $user->id : null,
            'verified_at' => $status === 'verified' ? now() : null,
            'verification_remarks' => $remarks,
        ]);

        InterviewRoundHistory::on('tenant')->create([
            'application_id' => $application->id,
            'interview_schedule_id' => null,
            'company_id' => $company->id,
            'branch_id' => $application->branch_id,
            'action' => 'candidate_document_'.$status,
            'old_stage' => $application->current_stage,
            'new_stage' => $application->current_stage,
            'old_value' => null,
            'new_value' => [
                'document_id' => $document->id,
                'document_type' => $document->document_type,
                'verification_status' => $status,
                'verified_by' => $user->id,
                'verified_by_name' => $user->name,
            ],
            'remarks' => $remarks,
            'performed_by' => $user->id,
            'created_at' => now(),
        ]);

        return $document->fresh();
    }

    public function candidateDocumentPath(Company $company, int $documentId, User $user): array
    {
        $company->makeCurrent();

        if (! in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true)) {
            abort(403);
        }

        $document = JobApplicationDocument::on('tenant')
            ->where('source_system', 'candidate-onboarding')
            ->findOrFail($documentId);
        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->findOrFail($document->job_application_id);
        $this->interviewScheduleService->assertBranchAccess($company, (int) $application->branch_id, $user->id);

        if (! Storage::disk('local')->exists($document->file_path)) {
            abort(404, 'Candidate document file not found.');
        }

        return [
            'path' => Storage::disk('local')->path($document->file_path),
            'name' => $document->original_name,
            'mime_type' => $document->mime_type,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getLoiHistory(Company $company, int $applicationId, User $user): array
    {
        $company->makeCurrent();
        $this->assertLoiRequester($company, $applicationId, $user);

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->with(['branch', 'department', 'designation', 'documents', 'hiringApprovals.emailLogs'])
            ->findOrFail($applicationId);
        $this->interviewScheduleService->assertBranchAccess($company, (int) $application->branch_id, $user->id);
        $report = $this->buildEvaluationReport($company, $application);

        return [
            'candidate' => $report['candidate'],
            'management_remarks' => $report['management']['remarks'] ?? null,
            'approvals' => $application->hiringApprovals->map(fn (HiringApproval $approval): array => [
                'id' => $approval->id,
                'status' => $approval->status,
                'proposed_ctc' => $approval->proposed_ctc,
                'proposed_joining_date' => $approval->proposed_joining_date?->format('Y-m-d'),
                'approved_ctc' => $approval->approved_ctc,
                'approved_joining_date' => $approval->approved_joining_date?->format('Y-m-d'),
                'compensation_details' => $approval->compensation_details,
                'work_location' => $approval->work_location,
                'management_remarks' => $approval->management_remarks,
                'request_remarks' => $approval->request_remarks,
                'requester_name' => $approval->requester_name,
                'requested_at' => $approval->requested_at?->toIso8601String(),
                'approved_by_name' => $approval->approved_by_name,
                'approved_at' => $approval->approved_at?->toIso8601String(),
                'rejected_by_name' => $approval->rejected_by_name,
                'rejected_at' => $approval->rejected_at?->toIso8601String(),
                'approval_remarks' => $approval->approval_remarks,
                'rejection_remarks' => $approval->rejection_remarks,
                'loi_send_requested_at' => $approval->loi_send_requested_at?->toIso8601String(),
                'loi_sent_at' => $approval->loi_sent_at?->toIso8601String(),
                'loi_send_failed_at' => $approval->loi_send_failed_at?->toIso8601String(),
                'loi_send_error' => $approval->loi_send_error,
                'required_documents' => $approval->required_documents_snapshot,
                'department_instructions' => $approval->department_instructions_snapshot,
                'submission_deadline_days' => $approval->submission_deadline_days_snapshot,
                'hr_contact_email' => $approval->hr_contact_email_snapshot,
                'email_logs' => $approval->emailLogs->map(fn (HiringWorkflowEmailLog $log): array => [
                    'event_type' => $log->event_type,
                    'recipient' => $log->recipient,
                    'status' => $log->status,
                    'queued_at' => $log->queued_at?->toIso8601String(),
                    'sent_at' => $log->sent_at?->toIso8601String(),
                    'failed_at' => $log->failed_at?->toIso8601String(),
                    'last_error' => $log->last_error,
                ])->values()->all(),
            ])->values()->all(),
            'documents' => $application->documents
                ->where('source_system', 'candidate-onboarding')
                ->map(fn (JobApplicationDocument $document): array => [
                    'id' => $document->id,
                    'document_type' => $document->document_type,
                    'original_name' => $document->original_name,
                    'verification_status' => $document->verification_status,
                    'verification_remarks' => $document->verification_remarks,
                    'verified_at' => $document->verified_at?->toIso8601String(),
                ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEvaluationReport(Company $company, JobApplication $application): array
    {
        $application->loadMissing(['branch', 'department', 'designation']);
        $rounds = [
            'hr' => $this->evaluationRound($application, 'written', 'hr'),
            'technical' => $this->evaluationRound($application, 'technical', 'technical'),
            'management' => $this->evaluationRound($application, 'final', 'management'),
        ];

        $referenceRows = collect($rounds)
            ->filter(fn (array $round): bool => $round['evaluation_id'] !== null)
            ->map(fn (array $round): array => [
                'schedule_id' => $round['schedule_id'],
                'evaluation_id' => $round['evaluation_id'],
                'evaluation_round_id' => $round['evaluation_round_id'],
            ])
            ->all();

        return [
            'candidate' => [
                'id' => $application->id,
                'name' => $application->full_name,
                'email' => $application->email,
                'phone' => $application->phone,
                'designation' => $application->designation?->name,
                'department' => $application->department?->name,
                'branch' => $application->branch?->name,
                'experience_years' => $application->total_experience_years,
                'expected_ctc' => $application->expected_ctc,
                'application_code' => $application->application_code,
                'resume_url' => $application->resume_path
                    ? URL::temporarySignedRoute(
                        'company.hiring-process.applications.resume',
                        now()->addDays(7),
                        ['id' => $application->id, 'company_id' => $company->id]
                    )
                    : null,
            ],
            'hr' => $rounds['hr'],
            'technical' => $rounds['technical'],
            'management' => $rounds['management'],
            'references' => $referenceRows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function evaluationRound(JobApplication $application, string $scheduleType, string $evaluationRoundType): array
    {
        $schedule = InterviewSchedule::on('tenant')
            ->where('application_id', $application->id)
            ->where('round_type', $scheduleType)
            ->latest('id')
            ->first();

        $evaluation = $schedule
            ? InterviewEvaluation::on('tenant')
                ->where('interview_schedule_id', $schedule->id)
                ->latest('id')
                ->first()
            : null;

        $evaluationRound = $evaluation
            ? InterviewEvaluationRound::on('tenant')
                ->with('answers')
                ->where('interview_evaluation_id', $evaluation->id)
                ->where('round_type', $evaluationRoundType)
                ->first()
            : null;

        $answers = $evaluationRound?->answers
            ->map(function (InterviewEvaluationAnswer $answer) use ($evaluationRoundType): array {
                $rating = $answer->rating === null ? null : (int) $answer->rating;
                $questionScore = $rating === null
                    ? null
                    : (self::QUESTION_POINTS[$evaluationRoundType][$rating] ?? null);

                return [
                    'question_text' => $answer->question_text,
                    'rating' => $rating,
                    'max_rating' => 3,
                    'question_score' => $questionScore,
                    'points' => $questionScore,
                    'remarks' => $answer->answer,
                ];
            })
            ->values()
            ->all() ?? [];

        return [
            'schedule_id' => $schedule?->id,
            'evaluation_id' => $evaluation?->id,
            'evaluation_round_id' => $evaluationRound?->id,
            'evaluator_name' => $evaluationRound?->evaluator_name ?? $schedule?->interviewer_name,
            'score' => $evaluationRound?->score ?? $evaluation?->score,
            'result' => $evaluation?->result,
            'decision' => $evaluationRoundType === 'management'
                ? match ($evaluationRound?->status) {
                    'pass' => 'pass',
                    'on_hold' => 'on_hold',
                    'fail' => 'reject',
                    default => null,
                }
                : null,
            'status' => $evaluationRound?->status ?? $evaluation?->result,
            'remarks' => $evaluationRound?->remarks ?? $evaluation?->feedback,
            'candidate_suitability' => $evaluationRound?->candidate_suitability,
            'strengths' => $evaluationRound?->strengths,
            'concerns' => $evaluationRound?->concerns,
            'salary_recommendation' => $evaluationRound?->salary_recommendation,
            'submitted_at' => $evaluationRound?->submitted_at?->toIso8601String()
                ?? $evaluation?->evaluated_at?->toIso8601String(),
            'answers' => $answers,
        ];
    }

    private function managementPrerequisitesMet(int $applicationId, array $technicalResults): bool
    {
        $writtenPassed = InterviewEvaluation::on('tenant')
            ->where('application_id', $applicationId)
            ->where('result', 'pass')
            ->whereHas('schedule', fn ($query) => $query->where('round_type', 'written'))
            ->exists();
        $technicalEligible = InterviewEvaluation::on('tenant')
            ->where('application_id', $applicationId)
            ->whereIn('result', $technicalResults)
            ->whereHas('schedule', fn ($query) => $query->where('round_type', 'technical'))
            ->exists();

        return $writtenPassed && $technicalEligible;
    }

    private function assertManagementScheduleStarted(InterviewSchedule $schedule): void
    {
        if ($schedule->scheduled_at && now()->lt($schedule->scheduled_at)) {
            $interviewTime = $schedule->scheduled_at->format('d M Y, h:i A');

            throw ValidationException::withMessages([
                'interview_schedule_id' => [
                    "The Management evaluation form opens at the scheduled interview time.\n\nInterview time: {$interviewTime}\n\nPlease try again after this time.",
                ],
            ]);
        }
    }

    private function assertManagementEvaluator(InterviewSchedule $schedule, User $user): void
    {
        if (in_array($user->user_type, ['Admin', 'Super Admin'], true)) {
            return;
        }

        if ($user->user_type !== 'Sub Admin' || (int) $schedule->interviewer_id !== (int) $user->id) {
            abort(403);
        }
    }

    private function assertLoiRequester(Company $company, int $applicationId, User $user): void
    {
        if (! in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true)) {
            abort(403);
        }

        if ($user->user_type !== 'Super Admin') {
            $hasActiveCompanyAccess = $user->companies()
                ->where('companies.id', $company->id)
                ->wherePivot('status', 'active')
                ->exists();

            if (! $hasActiveCompanyAccess) {
                abort(404);
            }
        }

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->findOrFail($applicationId);
        $this->interviewScheduleService->assertBranchAccess($company, (int) $application->branch_id, $user->id);
    }

    private function assertLoiEligible(JobApplication $application): void
    {
        if (! $this->managementPrerequisitesMet($application->id, ['pass', 'on_hold'])) {
            throw ValidationException::withMessages([
                'application_id' => ['HR Round 1 must be passed and Technical Round 2 must be passed or On Hold before requesting LOI permission.'],
            ]);
        }

        $management = $this->evaluationRound($application, 'final', 'management');
        if (! in_array($management['decision'], ['pass', 'on_hold'], true)) {
            throw ValidationException::withMessages([
                'application_id' => ['LOI permission is available only after Management Round 3 is passed or on hold.'],
            ]);
        }

        if ($application->application_status === 'rejected') {
            throw ValidationException::withMessages([
                'application_id' => ['Rejected candidates cannot enter the LOI workflow.'],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function onboardingConfiguration(JobApplication $application): array
    {
        $department = $application->department;
        $documents = $department?->loi_document_checklist;
        $documents = is_array($documents)
            ? array_values(array_filter($documents, fn ($label): bool => is_string($label) && trim($label) !== ''))
            : [];

        return [
            'required_documents' => $this->requiredOnboardingDocuments($documents),
            'department_instructions' => $department?->loi_onboarding_instructions,
            'submission_deadline_days' => $department?->loi_submission_deadline_days ?: 7,
            'hr_contact_email' => $department?->loi_hr_contact_email ?: $application->company?->email,
        ];
    }

    /**
     * @param  list<string>  $configuredDocuments
     * @return list<string>
     */
    private function requiredOnboardingDocuments(array $configuredDocuments): array
    {
        return collect([...self::DEFAULT_DOCUMENTS, ...$configuredDocuments])
            ->filter(fn ($label): bool => is_string($label) && trim($label) !== '')
            ->map(fn (string $label): string => trim($label))
            ->unique(fn (string $label): string => Str::lower($label))
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function resolveCompanyAdminRecipients(Company $company): array
    {
        return $company->users()
            ->where('users.user_type', 'Admin')
            ->where('users.status', 'active')
            ->wherePivot('status', 'active')
            ->wherePivot('role', 'admin')
            ->pluck('users.email')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function resolveHrRecipients(Company $company, JobApplication $application): array
    {
        $configuredEmail = $application->department?->loi_hr_contact_email;
        if ($configuredEmail) {
            return [$configuredEmail];
        }

        $recipients = $company->users()
            ->where('users.status', 'active')
            ->wherePivot('status', 'active')
            ->where(function ($query): void {
                $query->where('users.email', 'like', '%hr%')
                    ->orWhere('users.name', 'like', '%hr%')
                    ->orWhere('company_user_access.role', 'like', '%hr%');
            })
            ->pluck('users.email')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $recipients !== [] ? $recipients : $this->resolveCompanyAdminRecipients($company);
    }

    /**
     * @param  list<string>  $recipients
     * @param  array<string, mixed>  $context
     */
    private function queueWorkflowEmails(
        Company $company,
        JobApplication $application,
        ?HiringApproval $approval,
        string $eventType,
        string $eventKey,
        array $recipients,
        array $context
    ): void {
        foreach (array_unique($recipients) as $recipient) {
            if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'email' => ["The configured hiring workflow recipient [{$recipient}] is not a valid email address."],
                ]);
            }

            $key = hash('sha256', implode('|', [
                $eventType,
                $eventKey,
                strtolower($recipient),
            ]));

            $log = HiringWorkflowEmailLog::on('tenant')
                ->where('notification_key', $key)
                ->first();

            if ($log && in_array($log->status, ['queued', 'sending', 'sent'], true)) {
                continue;
            }

            if (! $log) {
                $log = $this->makeEmailLog(
                    $application,
                    $approval,
                    $eventType,
                    $recipient,
                    $key,
                    $context
                );
            } else {
                $log->update([
                    'status' => 'queued',
                    'queued_at' => now(),
                    'sent_at' => null,
                    'failed_at' => null,
                    'last_error' => null,
                    'metadata' => $context,
                ]);
            }

            $this->dispatchEmailJob($company, $log);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function makeEmailLog(
        JobApplication $application,
        ?HiringApproval $approval,
        string $eventType,
        string $recipient,
        string $notificationKey,
        array $context
    ): HiringWorkflowEmailLog {
        return HiringWorkflowEmailLog::on('tenant')->create([
            'application_id' => $application->id,
            'hiring_approval_id' => $approval?->id,
            'event_type' => $eventType,
            'recipient' => $recipient,
            'notification_key' => $notificationKey,
            'status' => 'queued',
            'queued_at' => now(),
            'metadata' => $context,
        ]);
    }

    private function dispatchEmailJob(Company $company, HiringWorkflowEmailLog $log): void
    {
        try {
            $job = new SendHiringWorkflowEmail(
                (int) $company->id,
                (int) $log->id,
                (int) $log->application_id,
                $log->hiring_approval_id ? (int) $log->hiring_approval_id : null
            );

            $delayMinutes = (int) ($log->metadata['delay_minutes'] ?? 0);
            if ($delayMinutes > 0) {
                $job->delay(now()->addMinutes($delayMinutes));
            }

            dispatch($job)->onQueue('emails')->afterCommit();
        } catch (Throwable $exception) {
            $log->update([
                'status' => 'failed',
                'failed_at' => now(),
                'last_error' => $exception->getMessage(),
            ]);

            if ($log->event_type === 'candidate_offer' && $log->hiring_approval_id) {
                HiringApproval::on('tenant')
                    ->whereKey($log->hiring_approval_id)
                    ->update([
                        'loi_send_failed_at' => now(),
                        'loi_send_error' => $exception->getMessage(),
                    ]);
            }

            throw $exception;
        }
    }

    private function resolveCompanyLogoUrl(Company $company): ?string
    {
        $logoPath = $company->logo_path;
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
