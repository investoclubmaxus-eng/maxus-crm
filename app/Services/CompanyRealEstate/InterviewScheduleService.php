<?php

namespace App\Services\CompanyRealEstate;

use App\Jobs\SendTechnicalFailureEmail;
use App\Mail\CompanyRealEstate\AdminHiringApprovalRequestMail;
use App\Mail\CompanyRealEstate\CandidateInterviewScheduleInvitationMail;
use App\Mail\CompanyRealEstate\CandidateLoiAndDocumentRequestMail;
use App\Mail\CompanyRealEstate\CandidateRejectionMail;
use App\Mail\CompanyRealEstate\CandidateRoundResultMail;
use App\Mail\CompanyRealEstate\HrHiringFinalDecisionMail;
use App\Mail\CompanyRealEstate\HrRoundTwoSummaryMail;
use App\Mail\CompanyRealEstate\InterviewerScheduleNotificationMail;
use App\Models\Company;
use App\Models\EvaluationQuestion;
use App\Models\HiringApproval;
use App\Models\InterviewEvaluation;
use App\Models\InterviewEvaluationAnswer;
use App\Models\InterviewEvaluationRound;
use App\Models\InterviewRoundHistory;
use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InterviewScheduleService
{
    /**
     * Ensure tenant table columns required for interviewer details and approval exist.
     */
    public function ensureTenantColumns(): void
    {
        try {
            if (Schema::connection('tenant')->hasTable('interview_schedules')) {
                try {
                    DB::connection('tenant')->statement('ALTER TABLE `interview_schedules` MODIFY COLUMN `interviewer_id` BIGINT UNSIGNED NULL');
                } catch (\Throwable $e) {
                }

                if (! Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_name')) {
                    DB::connection('tenant')->statement('ALTER TABLE `interview_schedules` ADD COLUMN `interviewer_name` VARCHAR(150) NULL AFTER `interviewer_id`');
                }
                if (! Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_email')) {
                    DB::connection('tenant')->statement('ALTER TABLE `interview_schedules` ADD COLUMN `interviewer_email` VARCHAR(150) NULL AFTER `interviewer_name`');
                }
                if (! Schema::connection('tenant')->hasColumn('interview_schedules', 'round_status')) {
                    DB::connection('tenant')->statement("ALTER TABLE `interview_schedules` ADD COLUMN `round_status` VARCHAR(30) NOT NULL DEFAULT 'pending' AFTER `status`");
                }
                if (! Schema::connection('tenant')->hasColumn('interview_schedules', 'expires_at')) {
                    DB::connection('tenant')->statement('ALTER TABLE `interview_schedules` ADD COLUMN `expires_at` DATETIME NULL AFTER `scheduled_at`');
                    DB::connection('tenant')->statement("UPDATE `interview_schedules` SET `expires_at` = CASE WHEN `round_type` IN ('technical', 'final') THEN DATE_ADD(`scheduled_at`, INTERVAL 24 HOUR) ELSE DATE_ADD(`scheduled_at`, INTERVAL 48 HOUR) END WHERE `expires_at` IS NULL AND `scheduled_at` IS NOT NULL");
                }
                try {
                    DB::connection('tenant')->statement(
                        "ALTER TABLE `interview_schedules` MODIFY COLUMN `round_status` ENUM('pending','pass','reject','expired','awaited') NOT NULL DEFAULT 'pending'"
                    );
                } catch (\Throwable $e) {
                }
                if (Schema::connection('tenant')->hasTable('interview_evaluations')) {
                    try {
                        DB::connection('tenant')->statement(
                            'ALTER TABLE `interview_evaluations` MODIFY COLUMN `interviewer_id` BIGINT UNSIGNED NULL'
                        );
                    } catch (\Throwable $e) {
                    }
                }
                // Enforce NULL for interviewer and meeting details on all Round 1 Written assessments
                try {
                    DB::connection('tenant')->table('interview_schedules')
                        ->where('round_type', 'written')
                        ->where(function ($q) {
                            $q->whereNotNull('interviewer_id')
                                ->orWhereNotNull('interviewer_name')
                                ->orWhereNotNull('interviewer_email')
                                ->orWhereNotNull('meeting_type')
                                ->orWhereNotNull('meeting_link')
                                ->orWhereNotNull('duration_minutes');
                        })
                        ->update([
                            'interviewer_id' => null,
                            'interviewer_name' => null,
                            'interviewer_email' => null,
                            'meeting_type' => null,
                            'meeting_link' => null,
                            'duration_minutes' => null,
                        ]);
                } catch (\Throwable $e) {
                }
            }

            if (Schema::connection('tenant')->hasTable('hiring_approvals')) {
                if (! Schema::connection('tenant')->hasColumn('hiring_approvals', 'approval_token')) {
                    Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table): void {
                        $table->string('approval_token', 100)->nullable();
                    });
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Tenant column auto-provision notice: '.$e->getMessage());
        }
    }

    /**
     * Get paginated candidates with their latest schedule for each interview round.
     */
    public function getSchedules(
        Company $company,
        array $filters = [],
        int $perPage = 15,
        ?int $userId = null
    ): LengthAwarePaginator {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        // Auto-expire unevaluated schedules after their round deadline.
        try {
            InterviewSchedule::on('tenant')
                ->where('company_id', $company->id)
                ->whereIn('status', ['scheduled', 'rescheduled'])
                ->where(function ($query) {
                    $query->where(function ($query) {
                        $query->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now());
                    })->orWhere(function ($query) {
                        $query->whereIn('round_type', ['technical', 'final'])
                            ->where('scheduled_at', '<=', now()->subHours(24));
                    })->orWhere(function ($query) {
                        $query->whereNull('expires_at')
                            ->whereNotIn('round_type', ['technical', 'final'])
                            ->where('scheduled_at', '<=', now()->subHours(48));
                    });
                })
                ->where('round_status', 'pending')
                ->update([
                    'status' => 'expired',
                    'round_status' => 'expired',
                ]);
        } catch (\Throwable $e) {
        }

        $query = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id);
        $this->applyBranchAccessScope($query, $company, $userId);

        if (! empty($filters['application_id'])) {
            $query->where('application_id', (int) $filters['application_id']);
        }

        if (! empty($filters['round_type']) && $filters['round_type'] !== 'all') {
            $query->where('round_type', $filters['round_type']);
        }

        if (! empty($filters['round_status']) && $filters['round_status'] !== 'all') {
            $query->where('round_status', $filters['round_status']);
        }

        if (! empty($filters['pending_approval'])) {
            $pendingApprovalApplicationIds = HiringApproval::on('tenant')
                ->where('company_id', $company->id)
                ->where('status', 'pending')
                ->select('application_id');

            $query->where('round_type', 'final')
                ->whereIn('application_id', $pendingApprovalApplicationIds);
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['branch_id']) && $filters['branch_id'] !== 'all') {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('interview_code', 'like', "%{$search}%")
                    ->orWhereHas('application', function ($appQ) use ($search) {
                        $appQ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%")
                            ->orWhere('application_code', 'like', "%{$search}%");
                    });
            });
        }

        $applicationPage = $query
            ->select('application_id')
            ->selectRaw('MAX(scheduled_at) as latest_scheduled_at')
            ->groupBy('application_id')
            ->orderByDesc('latest_scheduled_at')
            ->orderByDesc('application_id')
            ->paginate($perPage);
        $applicationIds = $applicationPage->getCollection()
            ->pluck('application_id')
            ->map(fn ($applicationId): int => (int) $applicationId)
            ->values();

        $schedules = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->whereIn('application_id', $applicationIds)
            ->with([
                'evaluations',
                'latestEvaluation',
                'branch',
                'interviewer:id,name,email',
                'application' => function ($query) {
                    $query->select(
                        'id',
                        'application_code',
                        'first_name',
                        'last_name',
                        'email',
                        'phone',
                        'total_experience_years',
                        'expected_ctc',
                        'resume_path',
                        'current_stage',
                        'application_status',
                        'branch_id',
                        'department_id',
                        'designation_id'
                    )->with(['department:id,name', 'designation:id,name', 'branch:id,name']);
                },
            ])
            ->orderByDesc('attempt_number')
            ->orderByDesc('id');
        if (! empty($filters['branch_id']) && $filters['branch_id'] !== 'all') {
            $schedules->where('branch_id', (int) $filters['branch_id']);
        }
        $this->applyBranchAccessScope($schedules, $company, $userId);
        $schedules = $schedules->get();

        $applicationsWithFinalRound = $applicationIds->isEmpty()
            ? collect()
            : InterviewSchedule::on('tenant')
                ->where('company_id', $company->id)
                ->whereIn('application_id', $applicationIds)
                ->where('round_type', 'final')
                ->pluck('application_id')
                ->map(fn ($id): int => (int) $id)
                ->unique();

        $latestManagementScheduleByApplication = $applicationIds->isEmpty()
            ? collect()
            : InterviewSchedule::on('tenant')
                ->where('company_id', $company->id)
                ->whereIn('application_id', $applicationIds)
                ->where('round_type', 'final')
                ->orderByDesc('id')
                ->get(['id', 'application_id'])
                ->unique('application_id')
                ->mapWithKeys(fn (InterviewSchedule $schedule): array => [
                    (int) $schedule->application_id => (int) $schedule->id,
                ]);

        $eligibleResultsByRound = $applicationIds->isEmpty()
            ? collect()
            : InterviewEvaluation::on('tenant')
                ->where('company_id', $company->id)
                ->whereIn('application_id', $applicationIds)
                ->whereIn('result', ['pass', 'on_hold'])
                ->with('schedule:id,round_type')
                ->get()
                ->groupBy('application_id');

        $approvalsByApp = $applicationIds->isEmpty()
            ? collect()
            : HiringApproval::on('tenant')
                ->where('company_id', $company->id)
                ->whereIn('application_id', $applicationIds)
                ->orderByDesc('id')
                ->get()
                ->groupBy('application_id');

        $schedules->each(function (InterviewSchedule $schedule) use ($applicationsWithFinalRound, $latestManagementScheduleByApplication, $eligibleResultsByRound, $approvalsByApp, $company): void {
            $evaluationResult = $schedule->latestEvaluation?->result;
            $schedule->setAttribute('reschedule_count', max(0, (int) $schedule->attempt_number - 1));
            $schedule->setAttribute('max_reschedules', 2);
            $schedule->setAttribute('can_reschedule', $schedule->round_type !== 'written'
                && ! $schedule->is_expired
                && (int) $schedule->attempt_number < 3
                && $schedule->latestEvaluation === null
                && ! (
                    $schedule->round_type === 'technical'
                    && $applicationsWithFinalRound->contains((int) $schedule->application_id)
                ));

            if (
                $schedule->round_type === 'technical'
                && $evaluationResult === null
                && ! $schedule->is_expired
            ) {
                $schedule->setAttribute('technical_evaluation_url', $this->technicalEvaluationUrl($company, $schedule));
            }

            $appEligibleResults = $eligibleResultsByRound->get($schedule->application_id, collect());
            $writtenPassed = $appEligibleResults->contains(
                fn (InterviewEvaluation $evaluation): bool => $evaluation->schedule?->round_type === 'written'
                    && $evaluation->result === 'pass'
            );
            $technicalCanProceed = $appEligibleResults->contains(
                fn (InterviewEvaluation $evaluation): bool => $evaluation->schedule?->round_type === 'technical'
                    && in_array($evaluation->result, ['pass', 'on_hold'], true)
            );
            $managementEligible = $writtenPassed && $technicalCanProceed;
            $isLatestManagementSchedule = $schedule->round_type === 'final'
                && $latestManagementScheduleByApplication->get((int) $schedule->application_id) === (int) $schedule->id;
            $managementDecisionComplete = $isLatestManagementSchedule
                && in_array($evaluationResult, ['pass', 'on_hold', 'awaited'], true);
            $managementLoiEligible = $managementEligible
                && $managementDecisionComplete
                && $schedule->application?->application_status !== 'rejected';

            /** @var HiringApproval|null $latestApproval */
            $latestApproval = $approvalsByApp->get($schedule->application_id, collect())->first();
            $hasActivePending = $latestApproval
                && $latestApproval->status === 'pending'
                && $latestApproval->approval_token_expires_at?->isFuture();
            $hasUnissuedApproved = $latestApproval
                && $latestApproval->status === 'approved'
                && ! $latestApproval->loi_sent_at;
            $hasSentLoi = (bool) $latestApproval?->loi_sent_at;

            $canInitiateLoi = $managementLoiEligible
                && ! $hasActivePending
                && ! $hasUnissuedApproved
                && ! $hasSentLoi;

            $canSendLoi = (bool) (
                $managementLoiEligible
                &&
                $latestApproval
                && $latestApproval->status === 'approved'
                && ! $latestApproval->loi_sent_at
                && ($latestApproval->loi_send_requested_at === null || $latestApproval->loi_send_failed_at !== null)
            );

            $schedule->setAttribute('management_eligible', $managementEligible);
            $schedule->setAttribute('management_loi_eligible', $managementLoiEligible);
            $schedule->setAttribute('can_initiate_loi', $canInitiateLoi);
            $schedule->setAttribute('can_send_loi', $canSendLoi);
            $schedule->setAttribute('latest_loi_approval', $latestApproval ? [
                'id' => $latestApproval->id,
                'status' => $latestApproval->status,
                'proposed_ctc' => $latestApproval->proposed_ctc,
                'proposed_joining_date' => $latestApproval->proposed_joining_date?->format('Y-m-d'),
                'approved_ctc' => $latestApproval->approved_ctc,
                'approved_joining_date' => $latestApproval->approved_joining_date?->format('Y-m-d'),
                'requester_name' => $latestApproval->requester_name,
                'requested_at' => $latestApproval->requested_at?->toIso8601String(),
                'approved_by_name' => $latestApproval->approved_by_name,
                'approved_at' => $latestApproval->approved_at?->toIso8601String(),
                'rejected_by_name' => $latestApproval->rejected_by_name,
                'rejected_at' => $latestApproval->rejected_at?->toIso8601String(),
                'approval_remarks' => $latestApproval->approval_remarks,
                'rejection_remarks' => $latestApproval->rejection_remarks,
                'loi_send_requested_at' => $latestApproval->loi_send_requested_at?->toIso8601String(),
                'loi_sent_at' => $latestApproval->loi_sent_at?->toIso8601String(),
                'loi_send_failed_at' => $latestApproval->loi_send_failed_at?->toIso8601String(),
                'loi_send_error' => $latestApproval->loi_send_error,
            ] : null);
        });

        $schedulesByApplication = $schedules
            ->groupBy('application_id')
            ->map(function (Collection $applicationSchedules): array {
                $latestScheduleByRound = $applicationSchedules
                    ->unique('round_type')
                    ->keyBy('round_type');
                $latestSchedule = $applicationSchedules
                    ->sortByDesc(fn (InterviewSchedule $schedule): int => $schedule->scheduled_at?->getTimestamp() ?? 0)
                    ->first();

                return [
                    'application_id' => (int) $latestSchedule->application_id,
                    'application' => $latestSchedule->application,
                    'latest_schedule' => $latestSchedule,
                    'rounds' => [
                        'written' => $latestScheduleByRound->get('written'),
                        'technical' => $latestScheduleByRound->get('technical'),
                        'final' => $latestScheduleByRound->get('final'),
                    ],
                ];
            });
        $groupedSchedules = $applicationIds
            ->map(fn (int $applicationId): ?array => $schedulesByApplication->get($applicationId))
            ->filter()
            ->values();

        return new LengthAwarePaginator(
            $groupedSchedules,
            $applicationPage->total(),
            $applicationPage->perPage(),
            $applicationPage->currentPage(),
            $applicationPage->getOptions()
        );
    }

    /**
     * Compute statistics for cards.
     */
    public function getStats(Company $company, ?int $userId = null): array
    {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        $base = InterviewSchedule::on('tenant')->where('company_id', $company->id);
        $branchIds = $this->accessibleBranchIds($company, $userId);
        if ($branchIds !== null) {
            $base->whereIn('branch_id', $branchIds);
        }

        $totalCandidates = (clone $base)->distinct()->count('application_id');
        $scheduledCount = (clone $base)->where('status', 'scheduled')->count();
        $completedCount = (clone $base)->where('status', 'completed')->count();
        $writtenCount = (clone $base)->where('round_type', 'written')->count();
        $technicalCount = (clone $base)->where('round_type', 'technical')->count();
        $finalCount = (clone $base)->where('round_type', 'final')->count();

        $pendingApprovals = HiringApproval::on('tenant')
            ->where('company_id', $company->id)
            ->where('status', 'pending');
        if ($branchIds !== null) {
            $pendingApprovals->whereIn('application_id', JobApplication::on('tenant')
                ->where('company_id', $company->id)
                ->whereIn('branch_id', $branchIds)
                ->select('id'));
        }
        $pendingApprovalCount = $pendingApprovals->count();

        return [
            'total' => $totalCandidates,
            'scheduled' => $scheduledCount,
            'completed' => $completedCount,
            'written_rounds' => $writtenCount,
            'technical_rounds' => $technicalCount,
            'final_rounds' => $finalCount,
            'pending_approvals' => $pendingApprovalCount,
        ];
    }

    /**
     * Generate unique interview code.
     */
    public function generateInterviewCode(Company $company): string
    {
        $company->makeCurrent();

        $year = now()->format('Y');
        $prefix = "INT-{$year}-";

        $last = InterviewSchedule::on('tenant')
            ->where('interview_code', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('interview_code');

        $nextSeq = 1;
        if ($last && preg_match('/INT-\d{4}-(\d+)/', $last, $matches)) {
            $nextSeq = (int) $matches[1] + 1;
        }

        return sprintf('%s%04d', $prefix, $nextSeq);
    }

    /**
     * Get single interview schedule details with full candidate dossier and logs.
     */
    public function getScheduleDetails(Company $company, int $scheduleId, ?int $userId = null): InterviewSchedule
    {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        $schedule = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->with([
                'application.department',
                'application.designation',
                'application.branch',
                'application.documents',
                'application.interviewSchedules.latestEvaluation.rounds.answers',
                'interviewer',
                'branch',
                'evaluations.interviewer',
                'latestEvaluation',
            ])
            ->findOrFail($scheduleId);
        $this->assertBranchAccess($company, (int) $schedule->branch_id, $userId);

        $roundEvaluationDetails = [];
        foreach ([
            'written' => 'hr',
            'technical' => 'technical',
            'final' => 'management',
        ] as $scheduleType => $evaluationRoundType) {
            $roundSchedule = $schedule->application->interviewSchedules
                ->where('round_type', $scheduleType)
                ->sortByDesc('id')
                ->first();
            $evaluation = $roundSchedule?->latestEvaluation;
            $evaluationRound = $evaluation?->rounds
                ->firstWhere('round_type', $evaluationRoundType);

            $roundEvaluationDetails[$scheduleType] = [
                'schedule' => $roundSchedule ? [
                    'id' => $roundSchedule->id,
                    'interview_code' => $roundSchedule->interview_code,
                    'attempt_number' => $roundSchedule->attempt_number,
                    'scheduled_at' => $roundSchedule->scheduled_at,
                    'interviewer_name' => $roundSchedule->interviewer_name,
                    'status' => $roundSchedule->status,
                ] : null,
                'evaluation' => $evaluation ? [
                    'result' => $evaluation->result,
                    'score' => $evaluationRound?->score ?? $evaluation->score,
                    'evaluator_name' => $evaluationRound?->evaluator_name
                        ?? $roundSchedule->interviewer_name,
                    'evaluated_at' => $evaluationRound?->submitted_at
                        ?? $evaluation->evaluated_at
                        ?? $evaluation->created_at,
                    'feedback' => $evaluationRound?->remarks ?? $evaluation->feedback,
                    'decision' => $evaluationRound?->status,
                    'candidate_suitability' => $evaluationRound?->candidate_suitability,
                    'strengths' => $evaluationRound?->strengths,
                    'concerns' => $evaluationRound?->concerns,
                    'salary_recommendation' => $evaluationRound?->salary_recommendation,
                    'answers' => $evaluationRound?->answers
                        ->map(fn (InterviewEvaluationAnswer $answer): array => [
                            'question_text' => $answer->question_text,
                            'rating' => $answer->rating,
                            'answer' => $answer->answer,
                        ])
                        ->values()
                        ->all() ?? [],
                ] : null,
            ];
        }
        $schedule->application->unsetRelation('interviewSchedules');
        $schedule->setAttribute('round_evaluation_details', $roundEvaluationDetails);

        $evaluationResult = $schedule->latestEvaluation?->result;
        $hasFinalRound = $schedule->round_type === 'technical'
            && InterviewSchedule::on('tenant')
                ->where('company_id', $company->id)
                ->where('application_id', $schedule->application_id)
                ->where('round_type', 'final')
                ->exists();
        $schedule->setAttribute('reschedule_count', max(0, (int) $schedule->attempt_number - 1));
        $schedule->setAttribute('max_reschedules', 2);
        $schedule->setAttribute('can_reschedule', $schedule->round_type !== 'written'
            && ! $schedule->is_expired
            && (int) $schedule->attempt_number < 3
            && $schedule->latestEvaluation === null
            && ! ($schedule->round_type === 'technical' && $hasFinalRound));

        if ($schedule->round_type === 'technical' && $evaluationResult === null && ! $schedule->is_expired) {
            $schedule->setAttribute('technical_evaluation_url', $this->technicalEvaluationUrl($company, $schedule));
        }

        return $schedule;
    }

    /**
     * Get candidate's round progression dossier and lock status.
     */
    public function getCandidateDossier(Company $company, int $applicationId, ?int $userId = null): array
    {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->with([
                'department:id,name',
                'designation:id,name',
                'branch:id,name',
                'interviewSchedules.evaluations',
                'interviewEvaluations',
                'hiringApproval',
                'roundHistories',
                'documents',
            ])
            ->findOrFail($applicationId);
        $this->assertBranchAccess($company, (int) $application->branch_id, $userId);

        $schedules = $application->interviewSchedules;
        $evaluations = $application->interviewEvaluations;

        // Written Round (Round 1)
        $r1Schedule = $schedules->firstWhere('round_type', 'written');
        $r1Eval = $evaluations->where('interview_schedule_id', $r1Schedule?->id)->last();
        $r1Passed = $r1Eval && $r1Eval->result === 'pass';
        $r1Expired = $r1Schedule?->is_expired ?? false;

        // Technical Round (Round 2)
        $r2Schedule = $schedules->firstWhere('round_type', 'technical');
        $r2Eval = $evaluations->where('interview_schedule_id', $r2Schedule?->id)->last();
        $r2Passed = $r2Eval && $r2Eval->result === 'pass';
        $r2OnHold = $r2Eval && $r2Eval->result === 'on_hold';
        $r2CanProceedToFinal = $r2Passed || $r2OnHold;
        $r2Failed = $r2Eval && $r2Eval->result === 'fail';
        $r2Expired = $r2Schedule?->is_expired ?? false;

        // Final Round (Round 3)
        $r3Schedule = $schedules->firstWhere('round_type', 'final');
        $r3Eval = $evaluations->where('interview_schedule_id', $r3Schedule?->id)->last();
        $r3Expired = $r3Schedule?->is_expired ?? false;

        // Approval status
        $approval = $application->hiringApproval;

        // Documents
        $documents = $application->documents->map(function ($doc) {
            return [
                'id' => $doc->id,
                'document_type' => $doc->document_type,
                'original_name' => $doc->original_name,
                'file_path' => $doc->file_path,
            ];
        });

        return [
            'application' => [
                'id' => $application->id,
                'application_code' => $application->application_code,
                'full_name' => $application->full_name,
                'first_name' => $application->first_name,
                'last_name' => $application->last_name,
                'email' => $application->email,
                'phone' => $application->phone,
                'alternate_phone' => $application->alternate_phone,
                'date_of_birth' => $application->date_of_birth?->format('Y-m-d'),
                'gender' => $application->gender,
                'current_location' => $application->current_location,
                'highest_qualification' => $application->highest_qualification,
                'total_experience_years' => $application->total_experience_years,
                'current_ctc' => $application->current_ctc,
                'expected_ctc' => $application->expected_ctc,
                'resume_path' => $application->resume_path,
                'current_stage' => $application->current_stage,
                'application_status' => $application->application_status,
                'branch' => $application->branch,
                'department' => $application->department,
                'designation' => $application->designation,
                'documents' => $documents,
            ],
            'has_designation' => ! empty($application->designation_id) || ! empty($application->designation),
            'next_suggested_round' => ! $r1Passed ? 'written' : (! $r2CanProceedToFinal ? 'technical' : 'final'),
            'rounds' => [
                'written' => [
                    'schedule' => $r1Schedule,
                    'evaluation' => $r1Eval,
                    'is_cleared' => (bool) $r1Passed,
                    'can_schedule' => ! $r1Passed && ! $r1Expired,
                    'is_completed' => (bool) $r1Passed,
                    'is_expired' => $r1Expired,
                ],
                'technical' => [
                    'schedule' => $r2Schedule,
                    'evaluation' => $r2Eval,
                    'is_cleared' => (bool) $r2Passed,
                    'can_schedule' => $r1Passed && ! $r2Schedule && ! $r2Eval && ! $r2Expired,
                    'can_reschedule' => $r2Schedule
                        && ! $r2Expired
                        && (int) $r2Schedule->attempt_number < 3
                        && ! $schedules->contains('round_type', 'final')
                        && ! $r2Eval,
                    'reschedule_count' => max(0, (int) ($r2Schedule?->attempt_number ?? 1) - 1),
                    'max_reschedules' => 2,
                    'is_completed' => (bool) $r2Eval,
                    'is_expired' => $r2Expired,
                    'lock_reason' => $r2Expired
                        ? 'Round 2 is auto-disabled after the 24-hour deadline.'
                        : (! $r1Passed ? 'Round 1 (Written) must be evaluated as Passed first.' : ($r2Failed ? 'Technical Round 2 has failed.' : ($r2Schedule ? 'Technical Round 2 is already scheduled.' : null))),
                ],
                'final' => [
                    'schedule' => $r3Schedule,
                    'evaluation' => $r3Eval,
                    'is_cleared' => (bool) $r3Eval,
                    'can_schedule' => $r2CanProceedToFinal && ! $r3Eval && ! $r3Expired,
                    'can_reschedule' => $r3Schedule
                        && ! $r3Expired
                        && (int) $r3Schedule->attempt_number < 3
                        && ! $r3Eval,
                    'reschedule_count' => max(0, (int) ($r3Schedule?->attempt_number ?? 1) - 1),
                    'max_reschedules' => 2,
                    'is_completed' => (bool) $r3Eval,
                    'is_expired' => $r3Expired,
                    'lock_reason' => $r3Expired
                        ? 'Round 3 is auto-disabled after the 24-hour deadline.'
                        : (! $r2CanProceedToFinal ? 'Round 2 (Technical) must be evaluated as Passed or On Hold first.' : ($r3Eval ? 'Round 3 has already been evaluated.' : null)),
                ],
            ],
            'approval' => $approval ? [
                'id' => $approval->id,
                'status' => $approval->status,
                'proposed_ctc' => $approval->proposed_ctc,
                'currency' => $approval->currency,
                'proposed_joining_date' => $approval->proposed_joining_date?->format('Y-m-d'),
                'requested_at' => $approval->requested_at?->format('Y-m-d H:i:s'),
                'approved_at' => $approval->approved_at?->format('Y-m-d H:i:s'),
                'loi_sent_at' => $approval->loi_sent_at?->format('Y-m-d H:i:s'),
                'loi_sent_by_name' => $approval->loi_sent_by_name,
                'remarks' => $approval->remarks,
            ] : null,
            'all_schedules' => $schedules,
            'all_history' => $application->roundHistories,
        ];
    }

    /**
     * Schedule a new interview round with sequential prerequisite checks.
     */
    public function scheduleRound(Company $company, array $data, ?int $userId): InterviewSchedule
    {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->with(['interviewSchedules', 'interviewEvaluations', 'designation'])
            ->findOrFail((int) $data['application_id']);

        // Prevent scheduling if candidate has no designation assigned
        if (empty($application->designation_id) && empty($application->designation)) {
            throw ValidationException::withMessages([
                'designation' => ['Cannot schedule interview: Candidate has no Designation / Role assigned. Please assign a designation in the application first.'],
            ]);
        }

        $roundType = $data['round_type'];
        $branchId = (int) ($data['branch_id'] ?? $application->branch_id ?? 0);

        if ($branchId !== (int) $application->branch_id) {
            throw ValidationException::withMessages([
                'branch_id' => ['The interview branch must match the candidate application branch.'],
            ]);
        }

        $this->assertBranchAccess($company, $branchId, $userId);

        if (Carbon::parse($data['scheduled_at'])->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'scheduled_at' => ['Interviews must be scheduled for a future date and time.'],
            ]);
        }

        $existingRoundSchedule = $application->interviewSchedules->firstWhere('round_type', $roundType);
        if ($existingRoundSchedule && $this->scheduleIsExpired($existingRoundSchedule)) {
            $this->assertScheduleNotExpired($existingRoundSchedule, 'round_type');
        }
        if ($roundType === 'technical' && $existingRoundSchedule) {
            throw ValidationException::withMessages([
                'round_type' => ['A Technical Round 2 interview is already scheduled for this candidate. Reschedule the existing interview instead.'],
            ]);
        }

        // Enforce sequential round prerequisites & prevent re-scheduling cleared rounds
        if ($roundType === 'written') {
            $writtenSchedule = $application->interviewSchedules->firstWhere('round_type', 'written');
            $writtenEval = $writtenSchedule ? $application->interviewEvaluations->where('interview_schedule_id', $writtenSchedule->id)->last() : null;
            if ($writtenEval && $writtenEval->result === 'pass') {
                throw ValidationException::withMessages([
                    'round_type' => ['Candidate has already completed and passed Round 1 (Written). Please schedule Round 2 (Technical).'],
                ]);
            }
        } elseif ($roundType === 'technical') {
            $writtenSchedule = $application->interviewSchedules->firstWhere('round_type', 'written');
            $writtenEval = $writtenSchedule ? $application->interviewEvaluations->where('interview_schedule_id', $writtenSchedule->id)->last() : null;

            if (! $writtenEval || $writtenEval->result !== 'pass') {
                throw ValidationException::withMessages([
                    'round_type' => ['Cannot schedule Technical Round: Candidate has not passed the Written Round yet.'],
                ]);
            }

            $techSchedule = $application->interviewSchedules->firstWhere('round_type', 'technical');
            $techEval = $techSchedule ? $application->interviewEvaluations->where('interview_schedule_id', $techSchedule->id)->last() : null;
            if ($techEval && $techEval->result === 'pass') {
                throw ValidationException::withMessages([
                    'round_type' => ['Candidate has already completed and passed Round 2 (Technical). Please schedule Round 3 (Final).'],
                ]);
            }
        } elseif ($roundType === 'final') {
            $techSchedule = $application->interviewSchedules->firstWhere('round_type', 'technical');
            $techEval = $techSchedule ? $application->interviewEvaluations->where('interview_schedule_id', $techSchedule->id)->last() : null;

            if (! $techEval || ! in_array($techEval->result, ['pass', 'on_hold'], true)) {
                throw ValidationException::withMessages([
                    'round_type' => ['Cannot schedule Final Round: Candidate must pass or be placed On Hold in the Technical Round first.'],
                ]);
            }
        }

        $code = $data['interview_code'] ?? $this->generateInterviewCode($company);

        // Resolve Interviewer name and email
        $interviewerName = $data['interviewer_name'] ?? null;
        $interviewerEmail = $data['interviewer_email'] ?? null;
        $interviewerId = $data['interviewer_id'] ?? null;

        if ((! $interviewerName || ! $interviewerEmail) && $interviewerId) {
            $interviewerUser = User::find($interviewerId);
            if ($interviewerUser) {
                $interviewerName = $interviewerName ?: $interviewerUser->name;
                $interviewerEmail = $interviewerEmail ?: $interviewerUser->email;
            }
        }

        if (! $interviewerId && $roundType !== 'technical') {
            $interviewerId = $userId ?? 1;
        }

        $schedule = DB::connection('tenant')->transaction(function () use ($company, $application, $data, $code, $userId, $roundType, $branchId, $interviewerId, $interviewerName, $interviewerEmail) {
            $lockedApplication = JobApplication::on('tenant')
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->findOrFail($application->id);

            if ((int) $lockedApplication->branch_id !== $branchId) {
                abort(404);
            }

            if ($roundType === 'technical') {
                $writtenScheduleId = InterviewSchedule::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('application_id', $lockedApplication->id)
                    ->where('round_type', 'written')
                    ->value('id');
                $writtenEvaluation = $writtenScheduleId
                    ? InterviewEvaluation::on('tenant')
                        ->where('interview_schedule_id', $writtenScheduleId)
                        ->where('company_id', $company->id)
                        ->first()
                    : null;

                if (! $writtenEvaluation || $writtenEvaluation->result !== 'pass') {
                    throw ValidationException::withMessages([
                        'round_type' => ['Cannot schedule Technical Round: Candidate has not passed the Written Round yet.'],
                    ]);
                }

                $technicalScheduleExists = InterviewSchedule::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('application_id', $lockedApplication->id)
                    ->where('round_type', 'technical')
                    ->exists();

                if ($technicalScheduleExists) {
                    throw ValidationException::withMessages([
                        'round_type' => ['A Technical Round 2 interview is already scheduled for this candidate. Reschedule the existing interview instead.'],
                    ]);
                }
            } elseif ($roundType === 'final') {
                $technicalScheduleId = InterviewSchedule::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('application_id', $lockedApplication->id)
                    ->where('round_type', 'technical')
                    ->value('id');
                $technicalEvaluation = $technicalScheduleId
                    ? InterviewEvaluation::on('tenant')
                        ->where('interview_schedule_id', $technicalScheduleId)
                        ->where('company_id', $company->id)
                        ->first()
                    : null;

                if (! $technicalEvaluation || ! in_array($technicalEvaluation->result, ['pass', 'on_hold'], true)) {
                    throw ValidationException::withMessages([
                        'round_type' => ['Cannot schedule Final Round: Candidate must pass or be placed On Hold in the Technical Round first.'],
                    ]);
                }
            }

            $hasNameCol = false;
            $hasEmailCol = false;
            try {
                $hasNameCol = Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_name');
                $hasEmailCol = Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_email');
            } catch (\Throwable $e) {
            }

            $insertData = [
                'interview_code' => $code,
                'application_id' => $application->id,
                'company_id' => $company->id,
                'branch_id' => ! empty($data['branch_id']) ? (int) $data['branch_id'] : ($application->branch_id ?? 0),
                'round_type' => $roundType,
                'attempt_number' => $roundType === 'technical' ? 1 : ($data['attempt_number'] ?? 1),
                'scheduled_at' => $data['scheduled_at'],
                'expires_at' => Carbon::parse($data['scheduled_at'])->addHours(
                    $this->deadlineHoursForRound($roundType)
                ),
                'duration_minutes' => $roundType === 'written' ? null : ($data['duration_minutes'] ?? 45),
                'interviewer_id' => $interviewerId,
                'meeting_type' => $data['meeting_type'] ?? 'online',
                'meeting_link' => $data['meeting_link'] ?? null,

                // Assessment file details
                'assessment_file_name' => $data['assessment_file_name'] ?? null,
                'assessment_file_path' => $data['assessment_file_path'] ?? null,
                'assessment_file_mime_type' => $data['assessment_file_mime_type'] ?? null,
                'assessment_file_size' => $data['assessment_file_size'] ?? null,

                'location' => $data['location'] ?? null,
                'status' => 'scheduled',
                'round_status' => 'pending',
                'remarks' => $data['remarks'] ?? null,
                'created_by' => $userId,
            ];

            if ($hasNameCol) {
                $insertData['interviewer_name'] = $interviewerName;
            }
            if ($hasEmailCol) {
                $insertData['interviewer_email'] = $interviewerEmail;
            }

            $sched = InterviewSchedule::on('tenant')->create($insertData);
            $sched->interviewer_name = $interviewerName;
            $sched->interviewer_email = $interviewerEmail;

            // Update application stage
            $application->update([
                'application_status' => 'interview',
                'current_stage' => 'interview',
                'updated_by' => $userId,
            ]);

            // Create round history audit record
            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => $sched->id,
                'company_id' => $company->id,
                'branch_id' => $sched->branch_id,
                'action' => "scheduled_{$roundType}",
                'old_stage' => $application->getOriginal('current_stage'),
                'new_stage' => 'interview',
                'old_value' => null,
                'new_value' => [
                    'interview_code' => $sched->interview_code,
                    'round_type' => $sched->round_type,
                    'scheduled_at' => (string) $sched->scheduled_at,
                    'duration_minutes' => $sched->duration_minutes,
                    'meeting_type' => $sched->meeting_type,
                    'status' => $sched->status,
                    'interviewer_name' => $sched->interviewer_name,
                    'interviewer_email' => $sched->interviewer_email,
                ],
                'remarks' => "Scheduled {$roundType} round for candidate.",
                'performed_by' => $userId,
                'created_at' => now(),
            ]);

            return $sched->load(['application', 'interviewer', 'branch']);
        });

        // =========================================================================
        // AUTOMATED APPOINTMENT EMAILS VIA QUEUE (BOTH CANDIDATE & INTERVIEWER)
        // =========================================================================
        try {
            // 1. Dispatch appointment invitation email to Candidate
            if ($application->email && $schedule->round_type !== 'written') {
                Mail::to($application->email)->queue(
                    new CandidateInterviewScheduleInvitationMail(
                        $application,
                        $schedule,
                        false,
                        $company->name,
                        null,
                        $schedule->assessment_file_path,
                        $schedule->assessment_file_name
                    )
                );
            }

            // 2. Dispatch assignment notification email to Interviewer
            $interviewerEmail = $schedule->interviewer_email ?: $schedule->interviewer?->email;
            if ($schedule->round_type !== 'written' && filled($interviewerEmail)) {
                $evaluationUrl = match ($schedule->round_type) {
                    'technical' => $this->technicalEvaluationUrl($company, $schedule),
                    'final' => $this->managementEvaluationUrl($company, $schedule),
                    default => null,
                };

                Mail::to($interviewerEmail)->queue(
                    new InterviewerScheduleNotificationMail(
                        $application,
                        $schedule,
                        false,
                        $company->name,
                        $evaluationUrl,
                        null,
                        $schedule->assessment_file_path,
                        $schedule->assessment_file_name
                    )
                );
            } elseif ($schedule->round_type !== 'written') {
                Log::warning('Interview assignment email was not sent because the interviewer has no email address.', [
                    'interview_schedule_id' => $schedule->id,
                    'company_id' => $company->id,
                ]);
            }
        } catch (\Throwable $mailErr) {
            Log::error('Failed sending interview appointment email: '.$mailErr->getMessage());
        }

        return $schedule;
    }

    /**
     * Automatically schedule the first round (written) for an application without manual form entry.
     */
    public function autoScheduleFirstRound(Company $company, int $applicationId, ?int $userId): array
    {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        $application = JobApplication::on('tenant')
            ->where('company_id', $company->id)
            ->with(['interviewSchedules.evaluations', 'designation', 'branch'])
            ->findOrFail($applicationId);
        $this->assertBranchAccess($company, (int) $application->branch_id, $userId);

        // Check designation requirement
        if (empty($application->designation_id) && empty($application->designation)) {
            throw ValidationException::withMessages([
                'designation' => ['Cannot schedule interview: Candidate has no Designation / Role assigned. Please assign a designation in the application first.'],
            ]);
        }

        // Check existing written schedule
        $existingWritten = $application->interviewSchedules->firstWhere('round_type', 'written');
        if ($existingWritten) {
            $latestEval = $existingWritten->evaluations->last();
            if ($latestEval && $latestEval->result === 'pass') {
                throw ValidationException::withMessages([
                    'round' => ['Candidate has already completed and passed Round 1 (Written). Next eligible round is Technical.'],
                ]);
            }

            if ($this->scheduleIsExpired($existingWritten)) {
                $this->assertScheduleNotExpired($existingWritten, 'round');
            }

            // If active and scheduled (and not expired)
            if ($existingWritten->status === 'scheduled' && ! $existingWritten->is_expired) {
                return [
                    'already_scheduled' => true,
                    'schedule' => $existingWritten->load(['application', 'branch']),
                    'message' => "Round 1 interview is already scheduled ({$existingWritten->interview_code}) for ".$existingWritten->scheduled_at->format('d M Y, h:i A').'.',
                ];
            }
        }

        // Auto-generate details (Round 1 Written Assessment is automated: no interviewer or meeting link needed)
        $code = $this->generateInterviewCode($company);
        $branchId = $application->branch_id ?? 0;
        $attemptNumber = $existingWritten ? ($existingWritten->attempt_number + 1) : 1;
        $scheduledAt = now();

        $schedule = DB::connection('tenant')->transaction(function () use (
            $company, $application, $code, $branchId, $attemptNumber, $scheduledAt, $userId
        ) {
            $hasNameCol = false;
            $hasEmailCol = false;
            try {
                $hasNameCol = Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_name');
                $hasEmailCol = Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_email');
            } catch (\Throwable $e) {
            }

            $insertData = [
                'interview_code' => $code,
                'application_id' => $application->id,
                'company_id' => $company->id,
                'branch_id' => $branchId,
                'round_type' => 'written',
                'attempt_number' => $attemptNumber,
                'scheduled_at' => $scheduledAt,
                'expires_at' => $scheduledAt->copy()->addHours(48),
                'duration_minutes' => null,
                'interviewer_id' => null, // Null for Round 1 as per requirements
                'meeting_type' => null, // Null for Round 1 as per requirements
                'meeting_link' => null, // Null for Round 1 as per requirements
                'location' => null,
                'status' => 'scheduled',
                'round_status' => 'pending',
                'remarks' => 'Round 1 Written Assessment automatically scheduled.',
                'created_by' => $userId,
            ];

            if ($hasNameCol) {
                $insertData['interviewer_name'] = null;
            }
            if ($hasEmailCol) {
                $insertData['interviewer_email'] = null;
            }

            $sched = InterviewSchedule::on('tenant')->create($insertData);
            $sched->interviewer_name = null;
            $sched->interviewer_email = null;

            // Update application status & stage
            $application->update([
                'application_status' => 'interview',
                'current_stage' => 'interview',
                'updated_by' => $userId,
            ]);

            // Audit history
            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => $sched->id,
                'company_id' => $company->id,
                'branch_id' => $sched->branch_id,
                'action' => 'auto_scheduled_written',
                'old_stage' => $application->getOriginal('current_stage') ?? 'screening',
                'new_stage' => 'interview',
                'old_value' => null,
                'new_value' => [
                    'interview_code' => $sched->interview_code,
                    'round_type' => 'written',
                    'scheduled_at' => (string) $sched->scheduled_at,
                    'duration_minutes' => $sched->duration_minutes,
                    'meeting_type' => $sched->meeting_type,
                    'status' => $sched->status,
                    'interviewer_name' => $sched->interviewer_name,
                    'interviewer_email' => $sched->interviewer_email,
                ],
                'remarks' => 'Round 1 (Written Assessment) automatically scheduled.',
                'performed_by' => $userId,
                'created_at' => now(),
            ]);

            return $sched;
        });

        // Dispatch emails via queue
        try {
            if ($application->email && $schedule->round_type !== 'written') {
                Mail::to($application->email)->queue(
                    new CandidateInterviewScheduleInvitationMail(
                        $application,
                        $schedule,
                        false,
                        $company->name,
                        null,
                        $schedule->assessment_file_path,
                        $schedule->assessment_file_name
                    )
                );
            }
            if (! empty($schedule->interviewer_email)) {
                if ($schedule->round_type !== 'written') {
                    Mail::to($schedule->interviewer_email)->queue(
                        new InterviewerScheduleNotificationMail(
                            $application,
                            $schedule,
                            false,
                            $company->name,
                            null,
                            null,
                            $schedule->assessment_file_path,
                            $schedule->assessment_file_name
                        )
                    );
                }
            }
        } catch (\Throwable $mailErr) {
            Log::error('Failed sending auto-scheduled interview email: '.$mailErr->getMessage());
        }

        return [
            'already_scheduled' => false,
            'schedule' => $schedule->load(['application', 'branch']),
            'message' => "Round 1 (Written Assessment) automatically scheduled! Code: {$schedule->interview_code} on ".$schedule->scheduled_at->format('d M Y, h:i A').'.',
        ];
    }

    /**
     * Reschedule an existing round.
     */
    public function rescheduleRound(Company $company, int $scheduleId, array $data, ?int $userId): InterviewSchedule
    {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        $schedule = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->with('application')
            ->findOrFail($scheduleId);

        if ($schedule->round_type === 'written') {
            throw ValidationException::withMessages([
                'interview_schedule_id' => ['Round 1 HR evaluations cannot be rescheduled.'],
            ]);
        }

        $this->assertScheduleNotExpired($schedule);
        $this->assertBranchAccess($company, (int) $schedule->branch_id, $userId);

        $updatedSchedule = DB::connection('tenant')->transaction(function () use ($company, $scheduleId, $data, $userId) {
            $schedule = InterviewSchedule::on('tenant')
                ->where('company_id', $company->id)
                ->with('application')
                ->lockForUpdate()
                ->findOrFail($scheduleId);

            if ($schedule->round_type === 'written') {
                throw ValidationException::withMessages([
                    'interview_schedule_id' => ['Round 1 HR evaluations cannot be rescheduled.'],
                ]);
            }

            if ($this->scheduleIsExpired($schedule)) {
                throw ValidationException::withMessages([
                    'interview_schedule_id' => [$this->expiredScheduleMessage($schedule)],
                ]);
            }

            $this->assertBranchAccess($company, (int) $schedule->branch_id, $userId);

            if ((int) $schedule->attempt_number >= 3) {
                throw ValidationException::withMessages([
                    'interview_schedule_id' => ['Interviews can be rescheduled a maximum of two times.'],
                ]);
            }

            $existingEvaluation = InterviewEvaluation::on('tenant')
                ->where('interview_schedule_id', $schedule->id)
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->first();

            if ($existingEvaluation) {
                throw ValidationException::withMessages([
                    'interview_schedule_id' => ['An evaluated interview cannot be rescheduled.'],
                ]);
            }

            if ($schedule->round_type === 'technical') {
                $nextRoundExists = InterviewSchedule::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('application_id', $schedule->application_id)
                    ->where('round_type', 'final')
                    ->exists();

                if ($nextRoundExists) {
                    throw ValidationException::withMessages([
                        'interview_schedule_id' => ['Technical Round 2 cannot be rescheduled after the candidate has moved to the Final Round.'],
                    ]);
                }

                if (Carbon::parse($data['scheduled_at'])->lessThanOrEqualTo(now())) {
                    throw ValidationException::withMessages([
                        'scheduled_at' => ['Technical interviews must be rescheduled for a future date and time.'],
                    ]);
                }
            }

            $oldSnapshot = [
                'scheduled_at' => (string) $schedule->scheduled_at,
                'duration_minutes' => $schedule->duration_minutes,
                'meeting_type' => $schedule->meeting_type,
                'meeting_link' => $schedule->meeting_link,
                'location' => $schedule->location,
                'status' => $schedule->status,
                'interviewer_id' => $schedule->interviewer_id,
                'attempt_number' => $schedule->attempt_number,
                'remarks' => $schedule->remarks,
            ];
            $interviewerName = $data['interviewer_name'] ?? $schedule->interviewer_name;
            $interviewerEmail = $data['interviewer_email'] ?? $schedule->interviewer_email;
            $nextAttempt = ((int) $schedule->attempt_number) + 1;

            $hasNameCol = false;
            $hasEmailCol = false;
            try {
                $hasNameCol = Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_name');
                $hasEmailCol = Schema::connection('tenant')->hasColumn('interview_schedules', 'interviewer_email');
            } catch (\Throwable $e) {
            }

            $updateData = [
                'scheduled_at' => $data['scheduled_at'],
                'expires_at' => Carbon::parse($data['scheduled_at'])->addHours(
                    $this->deadlineHoursForRound($schedule->round_type)
                ),
                'duration_minutes' => $schedule->round_type === 'written' ? null : ($data['duration_minutes'] ?? $schedule->duration_minutes),
                'meeting_type' => $data['meeting_type'] ?? $schedule->meeting_type,
                'meeting_link' => $data['meeting_link'] ?? $schedule->meeting_link,
                'location' => $data['location'] ?? $schedule->location,
                'interviewer_id' => $data['interviewer_id'] ?? $schedule->interviewer_id,
                'attempt_number' => $nextAttempt,
                'status' => 'rescheduled',
                'round_status' => 'pending',
            ];

            if ($hasNameCol) {
                $updateData['interviewer_name'] = $interviewerName;
            }
            if ($hasEmailCol) {
                $updateData['interviewer_email'] = $interviewerEmail;
            }

            $schedule->update($updateData);
            $schedule->interviewer_name = $interviewerName;
            $schedule->interviewer_email = $interviewerEmail;

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $schedule->application_id,
                'interview_schedule_id' => $schedule->id,
                'company_id' => $company->id,
                'branch_id' => $schedule->branch_id,
                'action' => "rescheduled_{$schedule->round_type}",
                'old_stage' => 'interview',
                'new_stage' => 'interview',
                'old_value' => $oldSnapshot,
                'new_value' => [
                    'scheduled_at' => (string) $schedule->scheduled_at,
                    'duration_minutes' => $schedule->duration_minutes,
                    'attempt_number' => $schedule->attempt_number,
                    'status' => $schedule->status,
                    'remarks' => $schedule->remarks,
                    'reschedule_reason' => $data['reschedule_reason'],
                ],
                'remarks' => $data['reschedule_reason'] ?? 'Interview slot rescheduled.',
                'performed_by' => $userId,
                'created_at' => now(),
            ]);

            return $schedule->load(['application', 'interviewer', 'branch']);
        });

        // =========================================================================
        // RESCHEDULE EMAILS VIA QUEUE (BOTH CANDIDATE & INTERVIEWER)
        // =========================================================================
        $evaluationUrl = match ($updatedSchedule->round_type) {
            'technical' => $this->technicalEvaluationUrl($company, $updatedSchedule),
            'final' => $this->managementEvaluationUrl($company, $updatedSchedule),
            default => null,
        };

        if ($updatedSchedule->application?->email && $updatedSchedule->round_type !== 'written') {
            Mail::to($updatedSchedule->application->email)->queue(
                new CandidateInterviewScheduleInvitationMail(
                    $updatedSchedule->application,
                    $updatedSchedule,
                    true,
                    $company->name,
                    $data['reschedule_reason'],
                    $updatedSchedule->assessment_file_path,
                    $updatedSchedule->assessment_file_name
                )
            );
        }

        $interviewerEmail = $updatedSchedule->interviewer_email ?: $updatedSchedule->interviewer?->email;
        if ($updatedSchedule->round_type !== 'written' && filled($interviewerEmail)) {
            Mail::to($interviewerEmail)->queue(
                new InterviewerScheduleNotificationMail(
                    $updatedSchedule->application,
                    $updatedSchedule,
                    true,
                    $company->name,
                    $evaluationUrl,
                    $data['reschedule_reason'],
                    $updatedSchedule->assessment_file_path,
                    $updatedSchedule->assessment_file_name
                )
            );
        } elseif ($updatedSchedule->round_type !== 'written') {
            Log::warning('Rescheduled interview assignment email was not sent because the interviewer has no email address.', [
                'interview_schedule_id' => $updatedSchedule->id,
                'company_id' => $company->id,
            ]);
        }

        return $updatedSchedule;
    }

    /**
     * Get the active HR questions and any saved Round 1 evaluation.
     *
     * @return array<string, mixed>
     */
    public function getHrEvaluation(Company $company, int $scheduleId, User $evaluator): array
    {
        $company->makeCurrent();

        $schedule = $this->findHrSchedule($company, $scheduleId, $evaluator);
        $this->assertHrScheduleStarted($schedule);
        $questions = $this->activeHrQuestions();
        $evaluation = InterviewEvaluation::on('tenant')
            ->where('interview_schedule_id', $schedule->id)
            ->where('company_id', $company->id)
            ->latest('id')
            ->first();
        $round = $evaluation
            ? InterviewEvaluationRound::on('tenant')
                ->with('answers')
                ->where('interview_evaluation_id', $evaluation->id)
                ->where('round_type', 'hr')
                ->first()
            : null;

        return [
            'schedule' => $schedule,
            'questions' => $questions,
            'evaluation' => $evaluation,
            'round' => $round,
        ];
    }

    /**
     * Persist HR Round 1 answers and advance or reject the application atomically.
     *
     * @param  array{answers: list<array{question_id: int, rating: int, remarks: string}>}  $data
     * @return array<string, mixed>
     */
    public function submitHrEvaluation(Company $company, int $scheduleId, array $data, User $evaluator): array
    {
        $company->makeCurrent();

        $schedule = $this->findHrSchedule($company, $scheduleId, $evaluator);
        $this->assertHrScheduleStarted($schedule);
        $this->assertScheduleNotExpired($schedule);

        $result = DB::connection('tenant')->transaction(function () use ($company, $scheduleId, $data, $evaluator) {
            $schedule = $this->findHrSchedule($company, $scheduleId, $evaluator, true);
            $this->assertHrScheduleStarted($schedule);

            if ($this->scheduleIsExpired($schedule)) {
                throw ValidationException::withMessages([
                    'interview_schedule_id' => ['This candidate round is auto-disabled after the 48-hour deadline. No further actions are allowed.'],
                ]);
            }

            $questions = $this->activeHrQuestions();

            if ($questions->count() !== 5) {
                throw ValidationException::withMessages([
                    'answers' => ['Exactly five active HR evaluation questions are required.'],
                ]);
            }

            $answersByQuestion = collect($data['answers'])->keyBy(
                fn (array $answer): int => (int) $answer['question_id']
            );
            $questionIds = $questions->pluck('id')->map(fn ($id): int => (int) $id);
            $answerQuestionIds = $answersByQuestion->keys()->map(fn ($id): int => (int) $id);

            if (
                $answersByQuestion->count() !== 5
                || $answerQuestionIds->diff($questionIds)->isNotEmpty()
                || $questionIds->diff($answerQuestionIds)->isNotEmpty()
            ) {
                throw ValidationException::withMessages([
                    'answers' => ['Submit one rating for each of the five active HR questions.'],
                ]);
            }

            $evaluation = InterviewEvaluation::on('tenant')
                ->where('interview_schedule_id', $schedule->id)
                ->where('company_id', $company->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $evaluation) {
                $evaluation = new InterviewEvaluation;
                $evaluation->interview_schedule_id = $schedule->id;
                $evaluation->application_id = $schedule->application_id;
                $evaluation->company_id = $company->id;
                $evaluation->branch_id = $schedule->branch_id;
            }

            $round = InterviewEvaluationRound::on('tenant')
                ->where('interview_evaluation_id', $evaluation->id)
                ->where('round_type', 'hr')
                ->lockForUpdate()
                ->first();

            if ($round && ($round->submitted_at !== null || $round->status !== 'pending')) {
                throw ValidationException::withMessages([
                    'evaluation' => ['The HR evaluation has already been submitted.'],
                ]);
            }

            if ($round?->answers()->exists()) {
                throw ValidationException::withMessages([
                    'evaluation' => ['This HR evaluation already contains saved answers and cannot be submitted again.'],
                ]);
            }

            $ratingPoints = [1 => 14, 2 => 17, 3 => 20];
            $totalRating = 0;
            $scoreInTenths = 0;

            foreach ($questions as $question) {
                $answer = $answersByQuestion->get((int) $question->id);
                $rating = (int) $answer['rating'];
                $totalRating += $rating;
                $scoreInTenths += $ratingPoints[$rating];
            }

            $score = $scoreInTenths / 10;
            $status = $score >= 7 ? 'pass' : 'fail';
            $roundStatus = $status === 'pass' ? 'pass' : 'reject';
            $submittedAt = now();

            $evaluation->fill([
                'interviewer_id' => $evaluator->id,
                'score' => $score,
                'result' => $status,
                'feedback' => null,
                'evaluated_at' => $submittedAt,
            ])->save();

            $round ??= new InterviewEvaluationRound;
            $round->fill([
                'interview_evaluation_id' => $evaluation->id,
                'round_type' => 'hr',
                'evaluator_id' => $evaluator->id,
                'evaluator_name' => $evaluator->name,
                'total_rating' => $totalRating,
                'score' => $score,
                'status' => $status,
                'submitted_at' => $submittedAt,
            ])->save();

            foreach ($questions as $question) {
                $answer = $answersByQuestion->get((int) $question->id);

                InterviewEvaluationAnswer::on('tenant')->create([
                    'evaluation_round_id' => $round->id,
                    'question_id' => $question->id,
                    'question_text' => $question->question_text,
                    'rating' => $answer['rating'],
                    'answer' => $answer['remarks'] ?? null,
                ]);
            }

            $schedule->update([
                'status' => 'completed',
                'round_status' => $roundStatus,
            ]);

            $application = $schedule->application;
            $rejectionRemarks = $questions
                ->map(fn (EvaluationQuestion $question): ?string => $answersByQuestion->get((int) $question->id)['remarks'] ?? null)
                ->filter()
                ->implode(' ');

            $application->update([
                'application_status' => $status === 'pass' ? 'interview' : 'rejected',
                'current_stage' => $status === 'pass' ? 'interview' : 'rejected',
                'rejection_reason' => $status === 'fail'
                    ? 'Not qualified in HR Round 1: '.$rejectionRemarks
                    : null,
                'updated_by' => $evaluator->id,
            ]);

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => $schedule->id,
                'company_id' => $company->id,
                'branch_id' => $schedule->branch_id,
                'action' => 'evaluated_written',
                'old_stage' => 'interview',
                'new_stage' => $status === 'pass' ? 'interview' : 'rejected',
                'old_value' => null,
                'new_value' => [
                    'round_type' => 'hr',
                    'score' => $score,
                    'result' => $status,
                ],
                'remarks' => "HR Round 1 evaluated with status: {$status}.",
                'performed_by' => $evaluator->id,
                'created_at' => $submittedAt,
            ]);

            return [
                'application' => $application,
                'evaluation' => $evaluation,
                'round' => $round->load('answers'),
                'schedule' => $schedule->fresh(),
                'score' => $score,
                'status' => $status,
            ];
        });

        if ($result['status'] === 'fail' && $result['application']->email) {
            try {
                Mail::to($result['application']->email)->later(
                    now()->addMinutes(30),
                    new CandidateRoundResultMail(
                        $result['application'],
                        $result['schedule'],
                        $result['evaluation'],
                        $company->name
                    )
                );
            } catch (\Throwable $mailError) {
                Log::error('Failed scheduling the HR Round 1 failure email: '.$mailError->getMessage(), [
                    'application_id' => $result['application']->id,
                ]);
            }
        }

        return $result;
    }

    /**
     * @return Collection<int, EvaluationQuestion>
     */
    private function activeHrQuestions(): Collection
    {
        $questions = EvaluationQuestion::on('tenant')
            ->where('round_type', 'hr')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'question_text', 'display_order']);

        if ($questions->count() !== 5) {
            throw ValidationException::withMessages([
                'questions' => ['Exactly five active HR evaluation questions are required.'],
            ]);
        }

        return $questions;
    }

    private function assertHrScheduleStarted(InterviewSchedule $schedule): void
    {
        if ($schedule->scheduled_at && now()->lt($schedule->scheduled_at)) {
            $interviewTime = $schedule->scheduled_at->format('d M Y, h:i A');

            throw ValidationException::withMessages([
                'interview_schedule_id' => [
                    "The HR evaluation form opens at the scheduled interview time.\n\nInterview time: {$interviewTime}\n\nPlease try again after this time.",
                ],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getTechnicalEvaluation(
        Company $company,
        int $scheduleId,
        ?User $evaluator = null,
        ?int $expectedAttempt = null
    ): array {
        $company->makeCurrent();
        $schedule = $this->findTechnicalSchedule($company, $scheduleId, $evaluator);
        $this->assertTechnicalRevision($schedule, $expectedAttempt);
        $this->assertScheduleNotExpired($schedule);

        $questions = $this->activeTechnicalQuestions();
        $evaluation = InterviewEvaluation::on('tenant')
            ->where('interview_schedule_id', $schedule->id)
            ->where('company_id', $company->id)
            ->latest('id')
            ->first();
        $round = $evaluation
            ? InterviewEvaluationRound::on('tenant')
                ->with('answers')
                ->where('interview_evaluation_id', $evaluation->id)
                ->where('round_type', 'technical')
                ->first()
            : null;

        return [
            'schedule' => $schedule,
            'questions' => $questions,
            'evaluation' => $evaluation,
            'round' => $round,
            'evaluation_url' => $this->technicalEvaluationUrl($company, $schedule),
        ];
    }

    /**
     * @param  array{answers: list<array{question_id: int, rating: int, remarks: string}>}  $data
     * @return array<string, mixed>
     */
    public function submitTechnicalEvaluation(
        Company $company,
        int $scheduleId,
        array $data,
        ?User $evaluator = null,
        ?string $evaluatorName = null,
        ?int $expectedAttempt = null
    ): array {
        $company->makeCurrent();
        $schedule = $this->findTechnicalSchedule($company, $scheduleId, $evaluator);
        $this->assertTechnicalRevision($schedule, $expectedAttempt);
        $this->assertScheduleNotExpired($schedule);

        $result = DB::connection('tenant')->transaction(function () use ($company, $scheduleId, $data, $evaluator, $evaluatorName, $expectedAttempt) {
            $schedule = InterviewSchedule::on('tenant')
                ->where('company_id', $company->id)
                ->where('round_type', 'technical')
                ->with(['application.branch', 'application.department', 'application.designation'])
                ->lockForUpdate()
                ->findOrFail($scheduleId);
            $this->assertTechnicalRevision($schedule, $expectedAttempt);
            $this->assertBranchAccess($company, (int) $schedule->branch_id, $evaluator?->id);

            if ($this->scheduleIsExpired($schedule)) {
                throw ValidationException::withMessages([
                    'interview_schedule_id' => [$this->expiredScheduleMessage($schedule)],
                ]);
            }

            $questions = $this->activeTechnicalQuestions();
            $answersByQuestion = collect($data['answers'])->keyBy(
                fn (array $answer): int => (int) $answer['question_id']
            );
            $questionIds = $questions->pluck('id')->map(fn ($id): int => (int) $id);
            $answerQuestionIds = $answersByQuestion->keys()->map(fn ($id): int => (int) $id);

            if (
                $questions->count() !== 5
                || $answersByQuestion->count() !== 5
                || $answerQuestionIds->diff($questionIds)->isNotEmpty()
                || $questionIds->diff($answerQuestionIds)->isNotEmpty()
            ) {
                throw ValidationException::withMessages([
                    'answers' => ['Submit one rating for each of the five active Technical questions.'],
                ]);
            }

            $application = JobApplication::on('tenant')
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->findOrFail($schedule->application_id);

            if ((int) $application->branch_id !== (int) $schedule->branch_id) {
                abort(404);
            }
            $this->assertTechnicalPrerequisite($company, $schedule);

            $evaluation = InterviewEvaluation::on('tenant')
                ->where('interview_schedule_id', $schedule->id)
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->first();

            if (! $evaluation) {
                $evaluation = new InterviewEvaluation;
                $evaluation->interview_schedule_id = $schedule->id;
                $evaluation->application_id = $schedule->application_id;
                $evaluation->company_id = $company->id;
                $evaluation->branch_id = $schedule->branch_id;
            }

            $round = $evaluation->exists
                ? InterviewEvaluationRound::on('tenant')
                    ->where('interview_evaluation_id', $evaluation->id)
                    ->where('round_type', 'technical')
                    ->lockForUpdate()
                    ->first()
                : null;

            if ($round && ($round->submitted_at !== null || $round->status !== 'pending')) {
                throw ValidationException::withMessages([
                    'evaluation' => ['The Technical evaluation has already been submitted.'],
                ]);
            }

            if ($round?->answers()->exists()) {
                throw ValidationException::withMessages([
                    'evaluation' => ['This Technical evaluation already contains saved answers and cannot be submitted again.'],
                ]);
            }

            $ratingPoints = [1 => 13, 2 => 15, 3 => 20];
            $totalRating = 0;
            $scoreInTenths = 0;

            foreach ($questions as $question) {
                $answer = $answersByQuestion->get((int) $question->id);
                $rating = (int) $answer['rating'];
                $totalRating += $rating;
                $scoreInTenths += $ratingPoints[$rating];
            }

            $score = $scoreInTenths / 10;
            $status = $scoreInTenths <= 70
                ? 'fail'
                : ($scoreInTenths <= 85 ? 'on_hold' : 'pass');
            $scheduleRoundStatus = $status === 'pass' ? 'pass' : ($status === 'fail' ? 'reject' : 'pending');
            $submittedAt = now();
            $resolvedEvaluatorName = $evaluatorName
                ?? $evaluator?->name
                ?? $schedule->interviewer_name
                ?? $schedule->interviewer?->name
                ?? 'Interviewer';

            $evaluation->fill([
                'interviewer_id' => $evaluator?->id ?? $schedule->interviewer_id,
                'score' => $score,
                'result' => $status,
                'feedback' => null,
                'evaluated_at' => $submittedAt,
            ])->save();

            $round ??= new InterviewEvaluationRound;
            $round->fill([
                'interview_evaluation_id' => $evaluation->id,
                'round_type' => 'technical',
                'evaluator_id' => $evaluator?->id ?? $schedule->interviewer_id,
                'evaluator_name' => $resolvedEvaluatorName,
                'total_rating' => $totalRating,
                'score' => $score,
                'status' => $status,
                'submitted_at' => $submittedAt,
            ])->save();

            foreach ($questions as $question) {
                $answer = $answersByQuestion->get((int) $question->id);
                InterviewEvaluationAnswer::on('tenant')->create([
                    'evaluation_round_id' => $round->id,
                    'question_id' => $question->id,
                    'question_text' => $question->question_text,
                    'rating' => $answer['rating'],
                    'answer' => $answer['remarks'] ?? null,
                ]);
            }

            $schedule->update([
                'status' => 'completed',
                'round_status' => $scheduleRoundStatus,
            ]);

            $application->update([
                'application_status' => $status === 'fail' ? 'rejected' : 'interview',
                'current_stage' => $status === 'fail' ? 'rejected' : 'interview',
                'rejection_reason' => $status === 'fail' ? 'Not qualified in Technical Round 2.' : null,
                'updated_by' => $evaluator?->id ?? $schedule->interviewer_id,
            ]);

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => $schedule->id,
                'company_id' => $company->id,
                'branch_id' => $schedule->branch_id,
                'action' => 'evaluated_technical',
                'old_stage' => 'interview',
                'new_stage' => $status === 'fail' ? 'rejected' : 'interview',
                'old_value' => null,
                'new_value' => [
                    'round_type' => 'technical',
                    'score' => $score,
                    'result' => $status,
                ],
                'remarks' => "Technical Round 2 evaluated with status: {$status}.",
                'performed_by' => $evaluator?->id ?? $schedule->interviewer_id,
                'created_at' => $submittedAt,
            ]);

            return [
                'application' => $application,
                'evaluation' => $evaluation,
                'round' => $round->load('answers'),
                'schedule' => $schedule->fresh(),
                'score' => $score,
                'status' => $status,
            ];
        });

        if ($result['status'] === 'fail') {
            SendTechnicalFailureEmail::dispatch(
                (int) $company->id,
                (int) $result['schedule']->id,
                (int) $result['evaluation']->id,
                (int) $result['round']->id
            );
        }

        if (in_array($result['status'], ['pass', 'on_hold'], true)) {
            try {
                $hrRecipients = $this->resolveHrRecipients($company);
                if (! empty($hrRecipients)) {
                    $summary = $this->buildConsolidatedRoundsSummary($company, $result['application']->id);
                    $technicalAnswers = $result['round']->answers
                        ->map(fn (InterviewEvaluationAnswer $answer): array => [
                            'question_text' => $answer->question_text,
                            'rating' => (int) $answer->rating,
                            'points' => [1 => 1.3, 2 => 1.5, 3 => 2.0][(int) $answer->rating],
                            'remarks' => $answer->answer,
                        ])
                        ->all();
                    $hrEvaluationDetails = $this->getHrEvaluationDetails(
                        $company,
                        (int) $result['application']->id
                    );

                    Mail::to($hrRecipients)->queue(
                        new HrRoundTwoSummaryMail(
                            $result['application'],
                            $summary,
                            $company->name,
                            $technicalAnswers,
                            $result['round']->evaluator_name,
                            $hrEvaluationDetails['answers'],
                            $hrEvaluationDetails['evaluator_name']
                        )
                    );
                }
            } catch (\Throwable $mailError) {
                Log::error('Failed sending Technical evaluation notification mail.', [
                    'application_id' => $result['application']->id,
                    'schedule_id' => $result['schedule']->id,
                    'exception' => $mailError,
                ]);
            }
        }

        return $result;
    }

    /**
     * @return Collection<int, EvaluationQuestion>
     */
    private function activeTechnicalQuestions(): Collection
    {
        $questions = EvaluationQuestion::on('tenant')
            ->where('round_type', 'technical')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get(['id', 'question_text', 'display_order']);

        if ($questions->count() !== 5) {
            throw ValidationException::withMessages([
                'questions' => ['Exactly five active Technical evaluation questions are required.'],
            ]);
        }

        return $questions;
    }

    private function technicalEvaluationUrl(Company $company, InterviewSchedule $schedule): string
    {
        $expiresAt = $schedule->expires_at
            ? Carbon::parse($schedule->expires_at)
            : Carbon::parse($schedule->scheduled_at)->addHours(24);
        $reference = $this->createTechnicalEvaluationReference(
            (int) $company->id,
            (int) $schedule->id,
            (int) $schedule->attempt_number
        );

        return URL::temporarySignedRoute(
            'api.interviews.technical-evaluations.show',
            $expiresAt,
            [
                'reference' => $reference,
            ]
        );
    }

    private function managementEvaluationUrl(Company $company, InterviewSchedule $schedule): string
    {
        $expiresAt = $schedule->expires_at
            ? Carbon::parse($schedule->expires_at)
            : Carbon::parse($schedule->scheduled_at)->addHours(24);
        $reference = $this->createManagementEvaluationReference(
            (int) $company->id,
            (int) $schedule->id,
            (int) $schedule->attempt_number
        );

        return URL::temporarySignedRoute(
            'api.interviews.management-evaluations',
            $expiresAt,
            ['reference' => $reference]
        );
    }

    public function createTechnicalEvaluationReference(int $companyId, int $scheduleId, int $revision): string
    {
        return $this->createEvaluationReference($companyId, $scheduleId, $revision);
    }

    public function createManagementEvaluationReference(int $companyId, int $scheduleId, int $revision): string
    {
        return $this->createEvaluationReference($companyId, $scheduleId, $revision);
    }

    private function createEvaluationReference(int $companyId, int $scheduleId, int $revision): string
    {
        if ($companyId < 1 || $scheduleId < 1 || $revision < 1) {
            throw new \InvalidArgumentException('Evaluation reference values must be positive integers.');
        }

        $encryptedReference = Crypt::encryptString("{$companyId}:{$scheduleId}:{$revision}");

        return rtrim(strtr(base64_encode($encryptedReference), '+/', '-_'), '=');
    }

    /**
     * @return array{company_id: int, schedule_id: int, revision: int}
     */
    public function decodeTechnicalEvaluationReference(string $reference): array
    {
        return $this->decodeEvaluationReference($reference);
    }

    /**
     * @return array{company_id: int, schedule_id: int, revision: int}
     */
    public function decodeManagementEvaluationReference(string $reference): array
    {
        return $this->decodeEvaluationReference($reference);
    }

    /**
     * @return array{company_id: int, schedule_id: int, revision: int}
     */
    private function decodeEvaluationReference(string $reference): array
    {
        $encodedReference = strtr($reference, '-_', '+/');
        $encodedReference .= str_repeat('=', (4 - strlen($encodedReference) % 4) % 4);
        $encryptedReference = base64_decode($encodedReference, true);

        if ($encryptedReference === false) {
            throw new \InvalidArgumentException('The evaluation reference is malformed.');
        }

        try {
            $decryptedReference = Crypt::decryptString($encryptedReference);
        } catch (DecryptException $exception) {
            throw new \InvalidArgumentException('The evaluation reference is invalid.', 0, $exception);
        }

        $identifiers = explode(':', $decryptedReference);

        if (count($identifiers) !== 3 || ! ctype_digit($identifiers[0]) || ! ctype_digit($identifiers[1]) || ! ctype_digit($identifiers[2])) {
            throw new \InvalidArgumentException('The evaluation reference is invalid.');
        }

        [$companyId, $scheduleId, $revision] = array_map('intval', $identifiers);

        if ($companyId < 1 || $scheduleId < 1 || $revision < 1) {
            throw new \InvalidArgumentException('The evaluation reference is invalid.');
        }

        return [
            'company_id' => $companyId,
            'schedule_id' => $scheduleId,
            'revision' => $revision,
        ];
    }

    private function findTechnicalSchedule(
        Company $company,
        int $scheduleId,
        ?User $evaluator = null,
        bool $lockForUpdate = false
    ): InterviewSchedule {
        $query = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->where('round_type', 'technical')
            ->with(['application', 'interviewer', 'branch']);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $schedule = $query->findOrFail($scheduleId);
        $application = $schedule->application;

        if (
            ! $application
            || (int) $application->company_id !== (int) $company->id
            || (int) $application->branch_id !== (int) $schedule->branch_id
        ) {
            abort(404);
        }

        $this->assertTechnicalPrerequisite($company, $schedule);

        if ($evaluator) {
            $this->assertBranchAccess($company, (int) $schedule->branch_id, (int) $evaluator->id);
        }

        return $schedule;
    }

    private function assertTechnicalRevision(InterviewSchedule $schedule, ?int $expectedAttempt): void
    {
        if ($expectedAttempt !== null && (int) $schedule->attempt_number !== $expectedAttempt) {
            abort(403, 'This Technical evaluation link has been replaced by a newer schedule.');
        }
    }

    private function assertTechnicalPrerequisite(Company $company, InterviewSchedule $schedule): void
    {
        $writtenScheduleId = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->where('application_id', $schedule->application_id)
            ->where('round_type', 'written')
            ->value('id');
        $writtenEvaluation = $writtenScheduleId
            ? InterviewEvaluation::on('tenant')
                ->where('company_id', $company->id)
                ->where('interview_schedule_id', $writtenScheduleId)
                ->first()
            : null;

        if (! $writtenEvaluation || $writtenEvaluation->result !== 'pass') {
            abort(404);
        }
    }

    public function assertBranchAccess(Company $company, int $branchId, ?int $userId): void
    {
        if (! $userId) {
            return;
        }

        $user = User::query()->findOrFail($userId);
        if ($user->user_type !== 'Sub Admin') {
            return;
        }

        $hasBranchAccess = DB::connection('tenant')
            ->table('branch_user_access')
            ->where('company_id', $company->id)
            ->where('user_id', $userId)
            ->where('branch_id', $branchId)
            ->where('status', 'active')
            ->exists();

        if (! $hasBranchAccess) {
            abort(404);
        }
    }

    private function applyBranchAccessScope(Builder $query, Company $company, ?int $userId): void
    {
        $branchIds = $this->accessibleBranchIds($company, $userId);
        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }
    }

    /**
     * @return SupportCollection<int, int>|null
     */
    private function accessibleBranchIds(Company $company, ?int $userId): ?SupportCollection
    {
        if (! $userId) {
            return null;
        }

        $user = User::query()->findOrFail($userId);
        if ($user->user_type !== 'Sub Admin') {
            return null;
        }

        return DB::connection('tenant')
            ->table('branch_user_access')
            ->where('company_id', $company->id)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->pluck('branch_id')
            ->map(fn ($branchId): int => (int) $branchId)
            ->values();
    }

    private function expiredScheduleMessage(InterviewSchedule $schedule): string
    {
        $hours = $this->deadlineHoursForRound($schedule->round_type);

        return "This candidate round is auto-disabled after the {$hours}-hour deadline. No further actions are allowed.";
    }

    private function deadlineHoursForRound(string $roundType): int
    {
        return in_array($roundType, ['technical', 'final'], true) ? 24 : 48;
    }

    private function findHrSchedule(Company $company, int $scheduleId, User $evaluator, bool $lockForUpdate = false): InterviewSchedule
    {
        $query = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->where('round_type', 'written')
            ->with('application');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $schedule = $query->findOrFail($scheduleId);
        $application = $schedule->application;

        if (
            ! $application
            || (int) $application->company_id !== (int) $company->id
            || (int) $application->branch_id !== (int) $schedule->branch_id
        ) {
            abort(404);
        }

        if ($evaluator->user_type === 'Sub Admin') {
            $hasBranchAccess = DB::connection('tenant')
                ->table('branch_user_access')
                ->where('company_id', $company->id)
                ->where('user_id', $evaluator->id)
                ->where('branch_id', $schedule->branch_id)
                ->where('status', 'active')
                ->exists();

            if (! $hasBranchAccess) {
                abort(404);
            }
        }

        return $schedule;
    }

    private function scheduleIsExpired(InterviewSchedule $schedule): bool
    {
        return $schedule->status === 'expired'
            || $schedule->round_status === 'expired'
            || $schedule->is_expired;
    }

    public function assertScheduleNotExpired(InterviewSchedule $schedule, string $field = 'interview_schedule_id'): void
    {
        if (! $this->scheduleIsExpired($schedule)) {
            return;
        }

        $schedule->update([
            'status' => 'expired',
            'round_status' => 'expired',
        ]);

        $deadlineHours = $this->deadlineHoursForRound($schedule->round_type);

        throw ValidationException::withMessages([
            $field => ["This candidate round is auto-disabled after the {$deadlineHours}-hour deadline. No further actions are allowed."],
        ]);
    }

    /**
     * Record evaluation and dispatch automated notification flow.
     */
    public function recordEvaluation(Company $company, array $data, ?int $userId): array
    {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        $schedule = InterviewSchedule::on('tenant')
            ->where('company_id', $company->id)
            ->with(['application.branch', 'application.department', 'application.designation'])
            ->findOrFail((int) $data['interview_schedule_id']);
        $this->assertBranchAccess($company, (int) $schedule->branch_id, $userId);

        $this->assertScheduleNotExpired($schedule);

        if ($schedule->round_type === 'written') {
            throw ValidationException::withMessages([
                'interview_schedule_id' => ['Use the HR Round 1 evaluation form to evaluate this round.'],
            ]);
        }

        if ($schedule->round_type === 'technical') {
            throw ValidationException::withMessages([
                'interview_schedule_id' => ['Use the signed Technical Round 2 evaluation form to evaluate this round.'],
            ]);
        }

        if ($schedule->round_type === 'final') {
            throw ValidationException::withMessages([
                'interview_schedule_id' => ['Use the Management Round 3 evaluation form to submit the final-round decision.'],
            ]);
        }

        $application = $schedule->application;
        $roundType = $schedule->round_type;
        $roundStatus = $data['round_status']
            ?? ($data['result'] === 'pass' ? 'pass' : ($data['result'] === 'fail' ? 'reject' : 'pending'));
        $result = $roundStatus === 'pass'
            ? 'pass'
            : ($roundStatus === 'reject' ? 'fail' : 'on_hold');

        $evaluation = DB::connection('tenant')->transaction(function () use ($company, $schedule, $application, $data, $result, $roundStatus, $userId) {
            $eval = InterviewEvaluation::on('tenant')->updateOrCreate(
                ['interview_schedule_id' => $schedule->id],
                [
                    'application_id' => $application->id,
                    'company_id' => $company->id,
                    'branch_id' => $schedule->branch_id,
                    'interviewer_id' => $schedule->interviewer_id,
                    'score' => $data['score'] ?? null,
                    'result' => $result,
                    'feedback' => $data['feedback'] ?? null,
                    'evaluated_at' => now(),
                ]
            );

            // Mark the round status and schedule status from the evaluation form.
            $schedule->update([
                'status' => $roundStatus === 'pending' ? 'scheduled' : 'completed',
                'round_status' => $roundStatus,
            ]);

            // Update candidate status if failed
            if ($result === 'fail') {
                $application->update([
                    'application_status' => 'rejected',
                    'current_stage' => 'rejected',
                    'rejection_reason' => "Not qualified in {$schedule->round_type} interview round: ".($data['feedback'] ?? ''),
                    'updated_by' => $userId,
                ]);
            }

            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $application->id,
                'interview_schedule_id' => $schedule->id,
                'company_id' => $company->id,
                'branch_id' => $schedule->branch_id,
                'action' => "evaluated_{$schedule->round_type}",
                'old_stage' => 'interview',
                'new_stage' => $result === 'fail' ? 'rejected' : 'interview',
                'old_value' => null,
                'new_value' => [
                    'round_type' => $schedule->round_type,
                    'score' => $eval->score,
                    'result' => $eval->result,
                    'feedback' => $eval->feedback,
                ],
                'remarks' => "Evaluated {$schedule->round_type} round with result: {$result}.",
                'performed_by' => $userId,
                'created_at' => now(),
            ]);

            return $eval;
        });

        // =========================================================================
        // AUTOMATED EMAIL NOTIFICATION DISPATCH (Async Queue / Safe Try-Catch)
        // =========================================================================
        try {
            if ($result === 'fail' && $application->email) {
                Mail::to($application->email)->later(
                    now()->addMinutes(30),
                    new CandidateRejectionMail(
                        $application,
                        'Final Management Round',
                        $data['feedback'] ?? null,
                        $company->name
                    )
                );
            }
        } catch (\Throwable $mailErr) {
            Log::error('Failed sending automated interview notification mail: '.$mailErr->getMessage(), [
                'round' => $roundType,
                'application_id' => $application->id,
            ]);
        }

        return [
            'schedule' => $schedule->fresh(['application', 'interviewer', 'evaluations']),
            'evaluation' => $evaluation,
            'message' => "Round {$roundType} evaluation recorded successfully.",
        ];
    }

    /**
     * Trigger Company Admin Hiring Permission Request after Round 3 evaluation.
     */
    public function triggerCompanyAdminApproval(Company $company, JobApplication $application, array $data, ?int $userId): HiringApproval
    {
        $company->makeCurrent();
        $this->ensureTenantColumns();

        $token = Str::random(48);

        $hasTokenCol = false;
        try {
            $hasTokenCol = Schema::connection('tenant')->hasColumn('hiring_approvals', 'approval_token');
        } catch (\Throwable $e) {
        }

        $approvalData = [
            'company_id' => $company->id,
            'branch_id' => $application->branch_id ?? 1,
            'designation_id' => $application->designation_id,
            'department_id' => $application->department_id,
            'proposed_ctc' => $data['proposed_ctc'] ?? $application->expected_ctc ?? 0,
            'currency' => 'INR',
            'proposed_joining_date' => $data['proposed_joining_date'] ?? now()->addDays(15)->format('Y-m-d'),
            'work_location' => $data['work_location'] ?? $application->branch?->name ?? 'Head Office',
            'status' => 'pending',
            'requested_by' => $userId,
            'requested_at' => now(),
        ];

        if ($hasTokenCol) {
            $approvalData['approval_token'] = $token;
        }

        $approval = HiringApproval::on('tenant')->updateOrCreate(
            ['application_id' => $application->id],
            $approvalData
        );
        $approval->approval_token = $token;

        // Gather all 3 rounds evaluation dossier
        $allRoundsSummary = $this->buildConsolidatedRoundsSummary($company, $application->id);

        // Prepare 1-click action URLs for email
        $baseUrl = config('app.url') ?? 'http://localhost:8000';
        $approveUrl = "{$baseUrl}/hiring-approval/action?token={$token}&action=approve";
        $rejectUrl = "{$baseUrl}/hiring-approval/action?token={$token}&action=reject";

        // Dispatch email to Company Admin via Queue
        $adminEmails = $this->resolveCompanyAdminRecipients($company);
        if (! empty($adminEmails)) {
            Mail::to($adminEmails)->queue(
                new AdminHiringApprovalRequestMail(
                    $application,
                    $approval,
                    $allRoundsSummary,
                    $approveUrl,
                    $rejectUrl,
                    $company->name
                )
            );
        }

        InterviewRoundHistory::on('tenant')->create([
            'application_id' => $application->id,
            'interview_schedule_id' => null,
            'company_id' => $company->id,
            'branch_id' => $application->branch_id ?? 1,
            'action' => 'admin_permission_requested',
            'old_stage' => 'interview',
            'new_stage' => 'interview',
            'old_value' => null,
            'new_value' => [
                'status' => 'pending',
                'proposed_ctc' => $approval->proposed_ctc,
                'admin_emails' => $adminEmails,
            ],
            'remarks' => 'All 3 rounds evaluated. Triggered permission email to Company Admin.',
            'performed_by' => $userId,
            'created_at' => now(),
        ]);

        return $approval;
    }

    /**
     * Process 1-click or authenticated Admin Decision on hiring approval.
     */
    public function respondHiringApproval(string $token, string $action, ?string $remarks, ?int $adminUserId = null): array
    {
        // Find approval across tenant DB
        $companies = Company::where('status', 'active')->get();
        $targetApproval = null;
        $matchedCompany = null;

        foreach ($companies as $comp) {
            $comp->makeCurrent();
            $this->ensureTenantColumns();
            if (Schema::connection('tenant')->hasColumn('hiring_approvals', 'approval_token')) {
                $appr = HiringApproval::on('tenant')->where('approval_token', $token)->first();
                if ($appr) {
                    $targetApproval = $appr;
                    $matchedCompany = $comp;
                    break;
                }
            }
        }

        if (! $targetApproval || ! $matchedCompany) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired hiring approval permission link.'],
            ]);
        }

        $matchedCompany->makeCurrent();

        if ($targetApproval->status !== 'pending') {
            return [
                'success' => false,
                'already_processed' => true,
                'status' => $targetApproval->status,
                'message' => "This hiring permission request has already been recorded as '{$targetApproval->status}'.",
                'candidate_name' => $targetApproval->application?->full_name,
            ];
        }

        $application = JobApplication::on('tenant')
            ->with(['branch', 'department', 'designation'])
            ->findOrFail($targetApproval->application_id);

        $isApproved = in_array(strtolower($action), ['approve', 'accept']);

        DB::connection('tenant')->transaction(function () use ($targetApproval, $application, $matchedCompany, $isApproved, $remarks, $adminUserId) {
            if ($isApproved) {
                // Update permission record
                $targetApproval->update([
                    'status' => 'approved',
                    'approved_by' => $adminUserId,
                    'approved_at' => now(),
                    'remarks' => $remarks ?? 'Approved by Company Admin via 1-click decision gate.',
                ]);

                // Update application to hired
                $application->update([
                    'application_status' => 'hired',
                    'current_stage' => 'hired',
                    'promoted_to_candidate_at' => now(),
                ]);

                InterviewRoundHistory::on('tenant')->create([
                    'application_id' => $application->id,
                    'company_id' => $matchedCompany->id,
                    'branch_id' => $application->branch_id ?? 1,
                    'action' => 'hiring_approved_by_admin',
                    'old_stage' => 'interview',
                    'new_stage' => 'hired',
                    'old_value' => ['permission_status' => 'pending'],
                    'new_value' => ['permission_status' => 'approved', 'application_status' => 'hired'],
                    'remarks' => 'Company Admin approved hiring. Triggered LOI and document submission.',
                    'performed_by' => $adminUserId,
                    'created_at' => now(),
                ]);
            } else {
                // Admin Rejected
                $targetApproval->update([
                    'status' => 'rejected',
                    'approved_by' => $adminUserId,
                    'approved_at' => now(),
                    'remarks' => $remarks ?? 'Rejected by Company Admin.',
                ]);

                $application->update([
                    'application_status' => 'rejected',
                    'current_stage' => 'rejected',
                    'rejection_reason' => $remarks ?? 'Declined during final administrative review.',
                ]);

                InterviewRoundHistory::on('tenant')->create([
                    'application_id' => $application->id,
                    'company_id' => $matchedCompany->id,
                    'branch_id' => $application->branch_id ?? 1,
                    'action' => 'hiring_rejected_by_admin',
                    'old_stage' => 'interview',
                    'new_stage' => 'rejected',
                    'old_value' => ['permission_status' => 'pending'],
                    'new_value' => ['permission_status' => 'rejected', 'application_status' => 'rejected'],
                    'remarks' => 'Company Admin declined hiring permission.',
                    'performed_by' => $adminUserId,
                    'created_at' => now(),
                ]);
            }
        });

        // Trigger post-decision emails via Queue
        try {
            $hrEmails = $this->resolveHrRecipients($matchedCompany);

            if ($isApproved) {
                // Send LOI + Document share email to Candidate via Queue
                if ($application->email) {
                    Mail::to($application->email)->queue(
                        new CandidateLoiAndDocumentRequestMail($application, $targetApproval, $matchedCompany->name)
                    );
                }

                // Send Hiring confirmation to Senior HR via Queue
                if (! empty($hrEmails)) {
                    Mail::to($hrEmails)->queue(
                        new HrHiringFinalDecisionMail($application, $targetApproval, 'approved', $remarks, $matchedCompany->name)
                    );
                }
            } else {
                // Send Rejection email to Candidate via Queue
                if ($application->email) {
                    Mail::to($application->email)->later(
                        now()->addMinutes(10),
                        new CandidateRejectionMail($application, 'Administrative Review', $remarks, $matchedCompany->name)
                    );
                }

                // Send Rejection notification to Senior HR via Queue
                if (! empty($hrEmails)) {
                    Mail::to($hrEmails)->queue(
                        new HrHiringFinalDecisionMail($application, $targetApproval, 'rejected', $remarks, $matchedCompany->name)
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::error('Failed sending post-approval emails: '.$e->getMessage());
        }

        return [
            'success' => true,
            'decision' => $isApproved ? 'approved' : 'rejected',
            'candidate_name' => $application->full_name,
            'company_name' => $matchedCompany->name,
            'message' => $isApproved
                ? "Hiring successfully approved! Candidate {$application->full_name} has been notified with the LOI & Document Request."
                : "Hiring permission declined. Candidate {$application->full_name} and HR have been notified.",
        ];
    }

    /**
     * Build consolidated summary of all interview rounds for a candidate.
     */
    protected function buildConsolidatedRoundsSummary(Company $company, int $applicationId): array
    {
        $company->makeCurrent();

        $schedules = InterviewSchedule::on('tenant')
            ->where('application_id', $applicationId)
            ->with(['evaluations' => fn ($q) => $q->latest()])
            ->orderBy('id', 'asc')
            ->get();

        $result = [];
        foreach ($schedules as $sched) {
            $eval = $sched->evaluations->first();
            $result[] = [
                'round_type' => $sched->round_type,
                'status' => $sched->status,
                'result' => $eval?->result ?? 'pending',
                'score' => $eval?->score,
                'feedback' => $eval?->feedback ?? 'No feedback entered',
                'date' => $sched->scheduled_at?->format('d M Y, h:i A'),
            ];
        }

        return $result;
    }

    /**
     * @return array{
     *     answers: list<array{question_text: string, rating: int, remarks: ?string}>,
     *     evaluator_name: ?string
     * }
     */
    private function getHrEvaluationDetails(Company $company, int $applicationId): array
    {
        $evaluation = InterviewEvaluation::on('tenant')
            ->where('company_id', $company->id)
            ->where('application_id', $applicationId)
            ->whereHas('schedule', fn (Builder $query) => $query->where('round_type', 'written'))
            ->latest('id')
            ->first();

        if (! $evaluation) {
            return [
                'answers' => [],
                'evaluator_name' => null,
            ];
        }

        $round = InterviewEvaluationRound::on('tenant')
            ->with('answers')
            ->where('interview_evaluation_id', $evaluation->id)
            ->where('round_type', 'hr')
            ->first();

        return [
            'answers' => $round?->answers
                ->map(fn (InterviewEvaluationAnswer $answer): array => [
                    'question_text' => $answer->question_text,
                    'rating' => (int) $answer->rating,
                    'remarks' => $answer->answer,
                ])
                ->all() ?? [],
            'evaluator_name' => $round?->evaluator_name,
        ];
    }

    /**
     * Resolve email addresses for Company Admins.
     */
    protected function resolveCompanyAdminRecipients(Company $company): array
    {
        $admins = $company->users()
            ->where('users.status', 'active')
            ->pluck('users.email')
            ->filter()
            ->unique()
            ->toArray();

        if (empty($admins)) {
            // Fallback to superadmins
            $admins = User::where('user_type', 'Super Admin')
                ->where('status', 'active')
                ->pluck('email')
                ->filter()
                ->unique()
                ->toArray();
        }

        return $admins;
    }

    /**
     * Resolve email addresses for Senior HR / HR Team.
     */
    protected function resolveHrRecipients(Company $company): array
    {
        $hrEmails = $company->users()
            ->where('users.status', 'active')
            ->where(function ($q) {
                $q->where('users.email', 'like', '%hr%')
                    ->orWhere('users.name', 'like', '%hr%')
                    ->orWhere('company_user_access.role', 'like', '%hr%');
            })
            ->pluck('users.email')
            ->filter()
            ->unique()
            ->toArray();

        if (empty($hrEmails)) {
            $hrEmails = $this->resolveCompanyAdminRecipients($company);
        }

        return $hrEmails;
    }
}
