<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\Interview\RescheduleInterviewRequest;
use App\Http\Requests\CompanyRealEstate\Interview\RespondHiringApprovalRequest;
use App\Http\Requests\CompanyRealEstate\Interview\StoreHrInterviewEvaluationRequest;
use App\Http\Requests\CompanyRealEstate\Interview\StoreInterviewEvaluationRequest;
use App\Http\Requests\CompanyRealEstate\Interview\StoreInterviewScheduleRequest;
use App\Http\Requests\CompanyRealEstate\Interview\StoreTechnicalInterviewEvaluationRequest;
use App\Models\Company;
use App\Services\CompanyRealEstate\InterviewScheduleService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class InterviewScheduleController extends Controller
{
    public function __construct(
        protected InterviewScheduleService $interviewService
    ) {}

    /**
     * Resolve the active company from request headers or user context.
     */
    protected function resolveCompany(Request $request): Company
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $companyId = $request->header('X-Company-Id')
            ?? $request->input('company_id')
            ?? $request->query('company_id');

        $isSuperAdmin = $user->user_type === 'Super Admin';

        if ($companyId) {
            $company = Company::where('id', $companyId)
                ->where('status', 'active')
                ->first();

            if (! $company) {
                abort(404, 'Selected company not found or inactive.');
            }

            if ($isSuperAdmin) {
                $company->makeCurrent();

                return $company;
            }

            $hasAccess = $user->companies()
                ->where('companies.id', $company->id)
                ->where('companies.status', 'active')
                ->wherePivot('status', 'active')
                ->exists();

            if ($hasAccess) {
                $company->makeCurrent();

                return $company;
            }

            abort(403, 'You do not have active access to this company.');
        }

        $userCompany = $user->companies()
            ->where('companies.status', 'active')
            ->wherePivot('status', 'active')
            ->orderByDesc('company_user_access.is_default')
            ->first();

        if ($userCompany) {
            $userCompany->makeCurrent();

            return $userCompany;
        }

        if ($isSuperAdmin) {
            $first = Company::where('status', 'active')->first();
            if ($first) {
                $first->makeCurrent();

                return $first;
            }
        }

        abort(403, 'No active company assigned or selected.');
    }

    /**
     * List candidates and their interview rounds with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $perPage = (int) $request->query('per_page', 15);

        $filters = [
            'search' => $request->query('search'),
            'round_type' => $request->query('round_type'),
            'round_status' => $request->query('round_status'),
            'status' => $request->query('status'),
            'pending_approval' => $request->boolean('pending_approval'),

            'branch_id' => $request->query('branch_id'),
            'application_id' => $request->query('application_id'),
        ];

        $schedules = $this->interviewService->getSchedules($company, $filters, $perPage, $request->user()?->id);
        $stats = $this->interviewService->getStats($company, $request->user()?->id);

        return response()->json([
            'success' => true,
            'message' => 'Interview schedules retrieved successfully.',
            'data' => $schedules->items(),
            'stats' => $stats,
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
            ],
            'pagination' => [
                'current_page' => $schedules->currentPage(),
                'last_page' => $schedules->lastPage(),
                'per_page' => $schedules->perPage(),
                'total' => $schedules->total(),
            ],
        ]);
    }

    /**
     * Get aggregate statistics for interview dashboard cards.
     */
    public function stats(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $stats = $this->interviewService->getStats($company, $request->user()?->id);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Get candidate's full interview dossier across rounds (Written, Technical, Final, Admin Approval).
     */
    public function candidateDossier(Request $request, int $applicationId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $dossier = $this->interviewService->getCandidateDossier($company, $applicationId, $request->user()?->id);

        return response()->json([
            'success' => true,
            'data' => $dossier,
        ]);
    }

    /**
     * Get single interview schedule details.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $schedule = $this->interviewService->getScheduleDetails($company, $id, $request->user()?->id);

        return response()->json([
            'success' => true,
            'data' => $schedule,
        ]);
    }

    /**
     * Generate next interview code.
     */
    public function nextCode(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $code = $this->interviewService->generateInterviewCode($company);

        return response()->json([
            'success' => true,
            'code' => $code,
        ]);
    }

    /**
     * Schedule a new interview round.
     */
    public function store(StoreInterviewScheduleRequest $request): JsonResponse
    {

        $company = $this->resolveCompany($request);
        $validated = $request->validated();

        // Assessment file upload
        if ($request->hasFile('assessment_file')) {
            $file = $request->file('assessment_file');

            $path = $file->store(
                "companies/{$company->id}/interview-assessments",
                'public' // change to 's3' if you use S3
            );

            $validated['assessment_file_path'] = $path;
            $validated['assessment_file_name'] = $file->getClientOriginalName();
            $validated['assessment_file_mime_type'] = $file->getClientMimeType();
            $validated['assessment_file_size'] = $file->getSize();
        }

        $schedule = $this->interviewService->scheduleRound(
            $company,
            $validated,
            $request->user()?->id
        );

        return response()->json([
            'success' => true,
            'message' => "Round '{$schedule->round_type}' scheduled successfully for candidate.",
            'data' => $schedule,
        ], 201);
    }

    /**
     * Automatically schedule first round (written) for candidate without redirecting to form.
     */
    public function autoScheduleFirstRound(Request $request, int $applicationId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $result = $this->interviewService->autoScheduleFirstRound(
            $company,
            $applicationId,
            $request->user()?->id
        );

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => $result['schedule'],
            'already_scheduled' => $result['already_scheduled'] ?? false,
        ]);
    }

    /**
     * Reschedule an existing interview.
     */
    public function reschedule(RescheduleInterviewRequest $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validated();

        $schedule = $this->interviewService->rescheduleRound(
            $company,
            $id,
            $validated,
            $request->user()?->id
        );

        return response()->json([
            'success' => true,
            'message' => "Interview slot rescheduled successfully (Attempt #{$schedule->attempt_number}).",
            'data' => $schedule,
        ]);
    }

    /**
     * Load active questions for the Round 1 HR evaluation.
     */
    public function hrEvaluation(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $result = $this->interviewService->getHrEvaluation($company, $id, $request->user());

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Submit the Round 1 HR answers and calculated score.
     */
    public function submitHrEvaluation(StoreHrInterviewEvaluationRequest $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $result = $this->interviewService->submitHrEvaluation(
            $company,
            $id,
            $request->validated(),
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'HR Round 1 evaluation submitted successfully.',
            'data' => $result,
        ]);
    }

    /**
     * Serve the public signed Technical evaluation page or its initial JSON payload.
     */
    public function technicalEvaluationLink(Request $request, string $reference): JsonResponse|Response|View
    {
        if (! $request->hasValidSignature()) {
            $expiresAt = filter_var($request->query('expires'), FILTER_VALIDATE_INT);
            $expired = $expiresAt !== false && $expiresAt <= now()->timestamp;

            return $this->technicalEvaluationUnavailable(
                $request,
                $expired,
                $expired
                    ? 'The 24-hour evaluation window has ended. This candidate can no longer be evaluated using this link.'
                    : 'This Technical evaluation link is invalid or has expired.'
            );
        }

        try {
            $identifiers = $this->interviewService->decodeTechnicalEvaluationReference($reference);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        try {
            $tenant = $this->resolveTechnicalCompany($identifiers['company_id']);
            $result = $this->interviewService->getTechnicalEvaluation(
                $tenant,
                $identifiers['schedule_id'],
                expectedAttempt: $identifiers['revision']
            );
        } catch (ModelNotFoundException) {
            return $this->technicalEvaluationUnavailable(
                $request,
                false,
                'This evaluation link is no longer available. Ask the hiring team for an updated link.'
            );
        } catch (ValidationException $exception) {
            if (array_key_exists('interview_schedule_id', $exception->errors())) {
                return $this->technicalEvaluationUnavailable(
                    $request,
                    true,
                    'The 24-hour evaluation window has ended. This candidate can no longer be evaluated using this link.'
                );
            }

            throw $exception;
        } catch (HttpException $exception) {
            if (
                $exception->getStatusCode() !== 403
                || $exception->getMessage() !== 'This Technical evaluation link has been replaced by a newer schedule.'
            ) {
                throw $exception;
            }

            return $this->technicalEvaluationUnavailable(
                $request,
                false,
                'This evaluation link was replaced when the interview was rescheduled. Use the latest interviewer email or refresh the Interviews list to open the current evaluation.'
            );
        }

        $schedule = $result['schedule'] ?? null;
        if ($schedule?->scheduled_at) {
            $scheduledAt = Carbon::parse($schedule->scheduled_at);

            if (now()->lt($scheduledAt)) {
                $formattedTime = $scheduledAt->format('d M Y, h:i A');

                return $this->technicalEvaluationUnavailable(
                    $request,
                    false,
                    "The technical evaluation form will open only at the scheduled interview time.\n\nInterview time: {$formattedTime}\n\nPlease try again after this time."
                );
            }
        }

        if (! $request->expectsJson()) {
            return view('app');
        }

        unset($result['evaluation_url']);

        return response()->json([
            'success' => true,
            'data' => $result,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function legacyTechnicalEvaluationLink(
        Request $request,
        int $company,
        int $schedule
    ): JsonResponse|RedirectResponse|Response {
        $expiresAt = filter_var($request->query('expires'), FILTER_VALIDATE_INT);
        $revision = filter_var($request->query('revision'), FILTER_VALIDATE_INT);
        $isExpired = $expiresAt !== false && $expiresAt <= now()->timestamp;

        if (! $request->hasValidSignature() && ! $isExpired) {
            return $this->technicalEvaluationUnavailable(
                $request,
                false,
                'This Technical evaluation link is invalid.'
            );
        }

        if ($expiresAt === false) {
            return $this->technicalEvaluationUnavailable(
                $request,
                false,
                'This Technical evaluation link is invalid.'
            );
        }

        if (! $isExpired) {
            $token = $request->query('token');
            if (! is_string($token) || strlen($token) !== 48 || $revision === false || $revision < 1) {
                return $this->technicalEvaluationUnavailable(
                    $request,
                    false,
                    'This Technical evaluation link is invalid.'
                );
            }
        } else {
            $revision = $revision !== false && $revision > 0 ? $revision : 1;
        }
        try {
            $tenant = $this->resolveTechnicalCompany($company);
            $scheduleModel = $this->interviewService->getScheduleDetails($tenant, $schedule);
        } catch (ModelNotFoundException) {
            return $this->technicalEvaluationUnavailable(
                $request,
                false,
                'This evaluation link is no longer available. Ask the hiring team for an updated link.'
            );
        }

        if ($scheduleModel->scheduled_at) {
            $scheduledAt = Carbon::parse($scheduleModel->scheduled_at);

            if (now()->lt($scheduledAt)) {
                $formattedTime = $scheduledAt->format('d M Y, h:i A');

                return $this->technicalEvaluationUnavailable(
                    $request,
                    false,
                    "The technical evaluation form will open only at the scheduled interview time.\n\nInterview time: {$formattedTime}\n\nPlease try again after this time."
                );
            }
        }

        try {
            $reference = $this->interviewService->createTechnicalEvaluationReference(
                $company,
                $schedule,
                (int) $revision
            );
        } catch (\InvalidArgumentException) {
            return $this->technicalEvaluationUnavailable(
                $request,
                false,
                'This Technical evaluation link is invalid.'
            );
        }

        if ($request->expectsJson() && $isExpired) {
            return $this->technicalEvaluationUnavailable(
                $request,
                true,
                'The 24-hour evaluation window has ended. This candidate can no longer be evaluated using this link.'
            );
        }

        $opaqueUrl = URL::temporarySignedRoute(
            'api.interviews.technical-evaluations.show',
            Carbon::createFromTimestamp($expiresAt),
            ['reference' => $reference]
        );

        return redirect()->to($opaqueUrl)->header('Cache-Control', 'no-store, private');
    }

    /**
     * Submit a Technical evaluation using the expiring signed interviewer link.
     */
    public function submitTechnicalEvaluation(
        StoreTechnicalInterviewEvaluationRequest $request,
        string $reference
    ): JsonResponse|Response {
        try {
            $identifiers = $this->interviewService->decodeTechnicalEvaluationReference($reference);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        try {
            $tenant = $this->resolveTechnicalCompany($identifiers['company_id']);
            $scheduleModel = $this->interviewService->getScheduleDetails(
                $tenant,
                $identifiers['schedule_id']
            );
        } catch (ModelNotFoundException) {
            return $this->technicalEvaluationUnavailable(
                $request,
                false,
                'This evaluation link is no longer available. Ask the hiring team for an updated link.'
            );
        }

        if ($scheduleModel->scheduled_at) {
            $scheduledAt = Carbon::parse($scheduleModel->scheduled_at);

            if (now()->lt($scheduledAt)) {
                $formattedTime = $scheduledAt->format('d M Y, h:i A');

                return response()->json([
                    'success' => false,
                    'message' => "The technical evaluation form will open only at the scheduled interview time. Interview time: {$formattedTime}",
                ], 403)->header('Cache-Control', 'no-store, private');
            }
        }

        $validated = $request->safe()->only(['answers']);
        try {
            $result = $this->interviewService->submitTechnicalEvaluation(
                $tenant,
                $identifiers['schedule_id'],
                $validated,
                expectedAttempt: $identifiers['revision']
            );
        } catch (ModelNotFoundException) {
            return $this->technicalEvaluationUnavailable(
                $request,
                false,
                'This evaluation link is no longer available. Ask the hiring team for an updated link.'
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Technical Round 2 evaluation submitted successfully.',
            'data' => $result,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function technicalEvaluationUnavailable(
        Request $request,
        bool $expired,
        string $message
    ): JsonResponse|Response {
        $status = $expired ? 410 : 403;

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'code' => $expired ? 'evaluation_expired' : 'evaluation_link_invalid',
                'message' => $message,
            ], $status)->header('Cache-Control', 'no-store, private');
        }

        return response()->view('technical-evaluation-unavailable', [
            'expired' => $expired,
            'message' => $message,
        ], $status)->header('Cache-Control', 'no-store, private');
    }

    /**
     * Record evaluation for a round (Pass / Fail / Score / Feedback).
     */
    public function evaluate(StoreInterviewEvaluationRequest $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validated();

        $result = $this->interviewService->recordEvaluation(
            $company,
            $validated,
            $request->user()?->id
        );

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => $result,
        ]);
    }

    /**
     * Process Company Admin Hiring Permission Decision (via 1-click token or authenticated portal).
     */
    public function respondApproval(RespondHiringApprovalRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $token = $validated['token'] ?? $request->query('token');

        if (! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Security token is required to record hiring permission.',
            ], 422);
        }

        try {
            $result = $this->interviewService->respondHiringApproval(
                $token,
                $validated['action'],
                $validated['remarks'] ?? null,
                $request->user()?->id
            );

            return response()->json($result);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => $ve->getMessage(),
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'An error occurred while recording hiring permission: '.$e->getMessage(),
            ], 500);
        }
    }

    private function resolveTechnicalCompany(int $companyId): Company
    {
        $company = Company::query()
            ->whereKey($companyId)
            ->where('status', 'active')
            ->firstOrFail();
        $company->makeCurrent();

        return $company;
    }
}
