<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\Interview\RespondHiringApprovalRequest;
use App\Http\Requests\CompanyRealEstate\Interview\StoreLoiPermissionRequest;
use App\Http\Requests\CompanyRealEstate\Interview\StoreManagementEvaluationRequest;
use App\Models\Company;
use App\Models\User;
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
        private InterviewScheduleService $interviewScheduleService
    ) {}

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
            'decision' => ['required', 'string', Rule::in(['pass', 'on_hold', 'reject'])],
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
