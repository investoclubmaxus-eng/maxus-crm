<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\Interview\RespondHiringApprovalRequest;
use App\Http\Requests\CompanyRealEstate\Interview\StoreLoiPermissionRequest;
use App\Http\Requests\CompanyRealEstate\Interview\StoreManagementEvaluationRequest;
use App\Models\BgvCase;
use App\Models\BgvCheck;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyRealEstate\BgvService;
use App\Services\CompanyRealEstate\HiringWorkflowService;
use App\Services\CompanyRealEstate\InterviewScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HiringWorkflowController extends Controller
{
    public function __construct(
        private HiringWorkflowService $hiringWorkflowService,
        private InterviewScheduleService $interviewScheduleService,
        private BgvService $bgvService
    ) {}

    public function bgvIndex(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'designation_id' => ['nullable', 'integer'],
            'candidate' => ['nullable', 'string', 'max:150'],
            'application_code' => ['nullable', 'string', 'max:100'],
            'bgv_status' => ['nullable', 'string', Rule::in(['pending', 'in_progress', 'on_hold', 'approved', 'rejected'])],
            'joining_date_from' => ['nullable', 'date'],
            'joining_date_to' => ['nullable', 'date', 'after_or_equal:joining_date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            ...$this->bgvService->getCases($company, $user, [
                ...$validated,
                'page' => (int) ($validated['page'] ?? 1),
                'per_page' => (int) ($validated['per_page'] ?? 15),
            ]),
        ]);
    }

    public function bgvShow(Request $request, int $caseId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'data' => $this->bgvService->getCaseDetails($company, $user, $caseId),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function updateBgvStatus(Request $request, int $caseId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $validated = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'status' => ['required', 'string', Rule::in(BgvCase::STATUSES)],
            'verification_category' => [
                'required',
                'string',
                Rule::in(['overall_status', ...BgvCheck::REQUIRED_CATEGORIES]),
            ],
            'remarks' => ['required', 'string', 'max:2000'],
            'documents_checked' => ['required', 'accepted'],
            'approve_exception' => ['sometimes', 'boolean'],
            'exception_remarks' => ['nullable', 'string', 'max:2000'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'message' => 'BGV case status updated.',
            'data' => $this->bgvService->updateCaseStatus($company, $user, $caseId, $validated),
        ]);
    }

    public function requestSeniorHrBgvPermission(Request $request, int $caseId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $validated = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'remarks' => ['required', 'string', 'max:2000'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'message' => 'Permission request email sent to Senior HR.',
            'data' => $this->bgvService->requestSeniorHrPermission($company, $user, $caseId, $validated),
        ]);
    }

    public function requestBgvDocuments(Request $request, int $caseId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $validated = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'remarks' => ['required', 'string', 'max:2000'],
            'requested_documents' => ['sometimes', 'array', 'max:10'],
            'requested_documents.*' => ['required', 'string', 'max:255'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'message' => 'The candidate has been sent a secure document request.',
            'data' => $this->bgvService->requestCandidateDocuments(
                $company,
                $user,
                $caseId,
                $validated
            ),
        ]);
    }

    public function updateBgvCheckStatus(Request $request, int $caseId, int $checkId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $validated = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'status' => ['required', 'string', Rule::in(BgvCheck::STATUSES)],
            'remarks' => ['required', 'string', 'max:2000'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'message' => 'BGV verification check updated.',
            'data' => $this->bgvService->updateCheckStatus(
                $company,
                $user,
                $caseId,
                $checkId,
                $validated
            ),
        ]);
    }

    public function reviewBgvDocument(Request $request, int $caseId, int $documentId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $validated = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'status' => ['required', 'string', Rule::in(['verified', 'rejected'])],
            'remarks' => ['required', 'string', 'max:2000'],
            'carefully_reviewed' => ['sometimes', 'accepted'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'message' => 'Candidate document review saved.',
            'data' => $this->bgvService->reviewCandidateDocument(
                $company,
                $user,
                $caseId,
                $documentId,
                [
                    'status' => $validated['status'],
                    'remarks' => $validated['remarks'],
                    ...(isset($validated['carefully_reviewed'])
                        ? ['carefully_reviewed' => true]
                        : []),
                ]
            ),
        ]);
    }

    public function resendBgvLoi(Request $request, int $approvalId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'message' => 'A new LOI document upload link has been queued for the candidate.',
            'data' => $this->bgvService->resendLoiForm($company, $user, $approvalId),
        ]);
    }

    public function previewBgvOfferLetter(Request $request, int $approvalId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'data' => $this->bgvService->previewOfferLetter($company, $user, $approvalId),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function sendBgvOfferLetter(Request $request, int $approvalId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'message' => 'The formal offer letter email has been queued for delivery.',
            'data' => $this->bgvService->sendOfferLetter($company, $user, $approvalId, false),
        ]);
    }

    public function resendBgvOfferLetter(Request $request, int $approvalId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'message' => 'The formal offer letter email has been queued for resend.',
            'data' => $this->bgvService->sendOfferLetter($company, $user, $approvalId, true),
        ]);
    }

    public function bgvOfferLetterHistory(Request $request, int $approvalId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Sub Admin', 'Super Admin'], true), 403);
        $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'data' => $this->bgvService->offerLetterHistory($company, $user, $approvalId),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function viewBgvOfferLetterPdf(
        Request $request,
        int $approvalId,
        int $offerLetterId
    ): BinaryFileResponse {
        $user = $this->authenticatedUser($request);
        $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $company = $this->resolveCompany($request, $user);
        $file = $this->bgvService->privateOfferLetterPdf($company, $user, $approvalId, $offerLetterId);

        return response()->file($file['path'], [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$file['name'].'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadBgvOfferLetterPdf(
        Request $request,
        int $approvalId,
        int $offerLetterId
    ): BinaryFileResponse {
        $user = $this->authenticatedUser($request);
        $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $company = $this->resolveCompany($request, $user);
        $file = $this->bgvService->privateOfferLetterPdf($company, $user, $approvalId, $offerLetterId);

        return response()->download($file['path'], $file['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function managementEvaluation(Request $request, int $id): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'data' => $this->hiringWorkflowService->getManagementEvaluation($company, $id, $user),
        ]);
    }

    public function submitManagementEvaluation(StoreManagementEvaluationRequest $request, int $id): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);
        $result = $this->hiringWorkflowService->submitManagementEvaluation(
            $company,
            $id,
            $request->validated(),
            $user
        );

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => $result,
        ]);
    }

    public function managementEvaluationLink(Request $request, string $reference): JsonResponse|View
    {
        try {
            $identifiers = $this->interviewScheduleService->decodeManagementEvaluationReference($reference);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        $company = Company::query()
            ->where('status', 'active')
            ->findOrFail($identifiers['company_id']);
        $company->makeCurrent();

        if ($request->isMethod('GET')) {
            if (! $request->expectsJson()) {
                return view('app');
            }

            $evaluation = $this->hiringWorkflowService->getManagementEvaluation(
                $company,
                $identifiers['schedule_id'],
                expectedAttempt: $identifiers['revision']
            );

            return response()->json([
                'success' => true,
                'data' => $evaluation,
            ])->header('Cache-Control', 'no-store, private');
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['pass', 'on_hold', 'awaited', 'reject'])],
            'remarks' => ['required', 'string', 'min:1', 'max:5000'],
        ]);
        $result = $this->hiringWorkflowService->submitManagementEvaluation(
            $company,
            $identifiers['schedule_id'],
            $validated,
            expectedAttempt: $identifiers['revision']
        );

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => $result,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function loiHistory(Request $request, int $applicationId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'data' => $this->hiringWorkflowService->getLoiHistory($company, $applicationId, $user),
        ]);
    }

    public function storeLoiPermission(StoreLoiPermissionRequest $request, int $applicationId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);
        $result = $this->hiringWorkflowService->createLoiPermission(
            $company,
            $applicationId,
            $request->validated(),
            $user
        );

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => $result,
        ], 201);
    }

    public function showLoiApproval(Request $request, string $token): JsonResponse
    {
        $company = $this->resolveLoiApprovalCompany($request);

        return response()->json([
            'success' => true,
            'data' => $this->hiringWorkflowService->getLoiApprovalForAdmin($company, $token),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function respondLoiApproval(RespondHiringApprovalRequest $request): JsonResponse
    {
        $company = $this->resolveLoiApprovalCompany($request);
        $validated = $request->validated();
        $result = $this->hiringWorkflowService->respondLoiApproval(
            $company,
            $validated['token'],
            $validated['action'],
            $validated['remarks'] ?? null
        );

        return response()->json($result)->header('Cache-Control', 'no-store, private');
    }

    public function previewFinalOffer(Request $request, int $applicationId, int $approvalId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);

        return response()->json([
            'success' => true,
            'data' => $this->hiringWorkflowService->previewFinalOffer(
                $company,
                $applicationId,
                $approvalId,
                $user
            ),
        ]);
    }

    public function sendFinalOffer(Request $request, int $applicationId, int $approvalId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);
        $result = $this->hiringWorkflowService->sendFinalOffer(
            $company,
            $applicationId,
            $approvalId,
            $user
        );

        return response()->json($result, 202);
    }

    public function verifyCandidateDocument(Request $request, int $applicationId, int $documentId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:verified,rejected'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);
        $document = $this->hiringWorkflowService->verifyCandidateDocument(
            $company,
            $applicationId,
            $documentId,
            $validated['status'],
            $validated['remarks'] ?? null,
            $user
        );

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $document->id,
                'verification_status' => $document->verification_status,
                'verified_at' => $document->verified_at?->toIso8601String(),
                'verification_remarks' => $document->verification_remarks,
            ],
        ]);
    }

    public function downloadCandidateDocument(Request $request, int $documentId): BinaryFileResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);
        $file = $this->hiringWorkflowService->candidateDocumentPath($company, $documentId, $user);

        return response()->download($file['path'], $file['name'], [
            'Content-Type' => $file['mime_type'] ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadCandidateLoiDocument(
        Request $request,
        int $applicationId,
        int $submissionId,
        int $documentId
    ): BinaryFileResponse {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);
        $file = $this->hiringWorkflowService->candidateLoiDocumentPath(
            $company,
            $applicationId,
            $submissionId,
            $documentId,
            $user
        );

        return response()->download($file['path'], $file['name'], [
            'Content-Type' => $file['mime_type'] ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reviewCandidateIdentityDocument(
        Request $request,
        int $applicationId,
        int $submissionId
    ): JsonResponse {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:verified,rejected'],
            'remarks' => ['required', 'string', 'max:2000'],
            'carefully_reviewed' => ['sometimes', 'accepted'],
        ]);
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request, $user);
        $result = $this->hiringWorkflowService->reviewCandidateIdentityDocument(
            $company,
            $applicationId,
            $submissionId,
            $validated['status'],
            $validated['remarks'],
            (bool) ($validated['carefully_reviewed'] ?? false),
            $user
        );

        return response()->json([
            'success' => true,
            'data' => [
                'submission_id' => $result['submission']->id,
                'identity_verification_method' => $result['submission']->identity_verification_method,
                'identity_verification_status' => $result['submission']->identity_verification_status,
                'identity_verified_at' => $result['submission']->identity_verified_at?->toIso8601String(),
                'carefully_reviewed' => $result['document']->carefully_reviewed,
                'reviewer_name' => $user->name,
                'reviewed_at' => $result['document']->reviewed_at?->toIso8601String(),
            ],
        ]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        return $user;
    }

    private function resolveCompany(Request $request, User $user): Company
    {
        $companyId = $request->header('X-Company-Id')
            ?? $request->input('company_id')
            ?? $request->query('company_id');

        if ($user->user_type === 'Super Admin') {
            $company = Company::query()
                ->where('status', 'active')
                ->when($companyId, fn ($query) => $query->whereKey($companyId))
                ->first();

            if (! $company) {
                abort(404, 'Selected company not found or inactive.');
            }

            $company->makeCurrent();

            return $company;
        }

        $companies = $user->companies()
            ->where('companies.status', 'active')
            ->wherePivot('status', 'active');

        if ($companyId) {
            $companies->where('companies.id', $companyId);
        } else {
            $companies->orderByDesc('company_user_access.is_default');
        }

        $company = $companies->first();
        if (! $company) {
            abort(403, 'No active access to the selected company.');
        }

        $company->makeCurrent();

        return $company;
    }

    private function resolveLoiApprovalCompany(Request $request): Company
    {
        $companyId = $request->header('X-Company-Id')
            ?? $request->input('company_id')
            ?? $request->query('company_id');

        if (! $companyId || ! ctype_digit((string) $companyId)) {
            abort(404, 'The Company Admin review link is invalid.');
        }

        $company = Company::query()
            ->where('status', 'active')
            ->findOrFail((int) $companyId);
        $company->makeCurrent();

        return $company;
    }
}
