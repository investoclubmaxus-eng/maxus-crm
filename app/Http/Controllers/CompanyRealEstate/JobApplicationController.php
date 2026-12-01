<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\JobApplication\StoreJobApplicationRequest;
use App\Http\Requests\CompanyRealEstate\JobApplication\UpdateJobApplicationRequest;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobApplicationDocument;
use App\Services\CompanyRealEstate\JobApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class JobApplicationController extends Controller
{
    public function __construct(
        protected JobApplicationService $jobApplicationService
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
     * Listing with filters & stats.
     */
    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $perPage = (int) $request->query('per_page', 10);

        $filters = [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'stage' => $request->query('stage'),
            'department_id' => $request->query('department_id'),
            'branch_id' => $request->query('branch_id'),
        ];

        $applications = $this->jobApplicationService->getApplications($company, $filters, $perPage);
        $stats = $this->jobApplicationService->getApplicationStats($company);

        return response()->json([
            'success' => true,
            'message' => 'Job applications retrieved successfully.',
            'data' => $applications->items(),
            'stats' => $stats,
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
                'industry' => $company->industry,
            ],
            'pagination' => [
                'current_page' => $applications->currentPage(),
                'last_page' => $applications->lastPage(),
                'per_page' => $applications->perPage(),
                'total' => $applications->total(),
            ],
        ]);
    }

    /**
     * Get aggregate statistics for cards.
     */
    public function stats(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $stats = $this->jobApplicationService->getApplicationStats($company);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Auto-generate next application code.
     */
    public function nextCode(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $code = $this->jobApplicationService->generateApplicationCode($company);

        return response()->json([
            'success' => true,
            'code' => $code,
        ]);
    }

    /**
     * Store new application.
     */
    public function store(StoreJobApplicationRequest $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validated();

        // Handle resume file upload if uploaded
        $resumeOriginalName = null;
        $resumeMime = null;
        $resumeSize = null;
        if ($request->hasFile('resume')) {
            $file = $request->file('resume');
            $path = $file->store('resumes', 'public');
            $validated['resume_path'] = asset('storage/'.$path);
            $resumeOriginalName = $file->getClientOriginalName();
            $resumeMime = $file->getClientMimeType();
            $resumeSize = $file->getSize();
        }

        // Handle additional document file upload if uploaded
        $additionalPath = null;
        $additionalOriginalName = null;
        $additionalMime = null;
        $additionalSize = null;
        if ($request->hasFile('additional_document')) {
            $file = $request->file('additional_document');
            $path = $file->store('documents', 'public');
            $additionalPath = asset('storage/'.$path);
            $additionalOriginalName = $file->getClientOriginalName();
            $additionalMime = $file->getClientMimeType();
            $additionalSize = $file->getSize();
        } elseif (! empty($validated['additional_document_path'])) {
            $additionalPath = $validated['additional_document_path'];
            $additionalOriginalName = basename(parse_url($additionalPath, PHP_URL_PATH) ?: 'Additional_Document.pdf');
        }

        unset($validated['additional_document'], $validated['additional_document_path']);

        $application = $this->jobApplicationService->createApplication(
            $company,
            $validated,
            $request->user()?->id
        );

        $this->syncDocuments(
            $application,
            $validated['resume_path'] ?? null,
            $resumeOriginalName,
            $resumeMime,
            $resumeSize,
            $additionalPath,
            $additionalOriginalName,
            $additionalMime,
            $additionalSize,
            false
        );

        $application->load('documents');

        return response()->json([
            'success' => true,
            'message' => 'Job application created successfully.',
            'data' => $application,
        ], 201);
    }

    /**
     * Show single application.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $application = $this->jobApplicationService->getById($company, $id);

        return response()->json([
            'success' => true,
            'data' => $application,
        ]);
    }

    /**
     * Update existing application.
     */
    public function update(UpdateJobApplicationRequest $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validated();

        $resumeOriginalName = null;
        $resumeMime = null;
        $resumeSize = null;
        if ($request->hasFile('resume')) {
            $file = $request->file('resume');
            $path = $file->store('resumes', 'public');
            $validated['resume_path'] = asset('storage/'.$path);
            $resumeOriginalName = $file->getClientOriginalName();
            $resumeMime = $file->getClientMimeType();
            $resumeSize = $file->getSize();
        }

        $additionalPath = null;
        $additionalOriginalName = null;
        $additionalMime = null;
        $additionalSize = null;
        if ($request->hasFile('additional_document')) {
            $file = $request->file('additional_document');
            $path = $file->store('documents', 'public');
            $additionalPath = asset('storage/'.$path);
            $additionalOriginalName = $file->getClientOriginalName();
            $additionalMime = $file->getClientMimeType();
            $additionalSize = $file->getSize();
        } elseif (! empty($validated['additional_document_path'])) {
            $additionalPath = $validated['additional_document_path'];
            $additionalOriginalName = basename(parse_url($additionalPath, PHP_URL_PATH) ?: 'Additional_Document.pdf');
        }

        $clearAdditional = $request->has('additional_document_path') && empty($additionalPath);
        unset($validated['additional_document'], $validated['additional_document_path']);

        $application = $this->jobApplicationService->updateApplication(
            $company,
            $id,
            $validated,
            $request->user()?->id
        );

        $this->syncDocuments(
            $application,
            $validated['resume_path'] ?? null,
            $resumeOriginalName,
            $resumeMime,
            $resumeSize,
            $additionalPath,
            $additionalOriginalName,
            $additionalMime,
            $additionalSize,
            $clearAdditional
        );

        $application->load('documents');

        return response()->json([
            'success' => true,
            'message' => 'Job application updated successfully.',
            'data' => $application,
        ]);
    }

    /**
     * Update application status / stage.
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['submitted', 'screening', 'shortlisted', 'interview', 'hired', 'rejected'])],
            'stage' => ['nullable', 'string', Rule::in(['screening', 'interview', 'offer', 'hired', 'rejected'])],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $application = $this->jobApplicationService->updateStatus(
            $company,
            $id,
            $validated['status'],
            $validated['stage'] ?? null,
            $validated['remarks'] ?? null,
            $request->user()?->id
        );

        return response()->json([
            'success' => true,
            'message' => "Application status updated to '{$validated['status']}'.",
            'data' => $application,
        ]);
    }

    /**
     * Soft delete an application.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $this->jobApplicationService->deleteApplication($company, $id);

        return response()->json([
            'success' => true,
            'message' => 'Job application deleted successfully.',
        ]);
    }

    /**
     * Download or preview candidate resume document.
     */
    public function downloadResume(Request $request, int $id)
    {
        $company = null;
        try {
            $company = $this->resolveCompany($request);
        } catch (\Throwable $e) {
            $companyId = $request->header('X-Company-Id') ?? $request->query('company_id');
            if ($companyId) {
                $company = Company::find($companyId);
            }
            if (! $company) {
                $company = Company::first();
            }
            if ($company) {
                $company->makeCurrent();
            }
        }

        $application = null;
        try {
            $application = $this->jobApplicationService->getById($company, $id);
        } catch (\Throwable $e) {
            $application = JobApplication::find($id);
        }

        if (! $application || empty($application->resume_path)) {
            abort(404, 'Resume document not available for this candidate.');
        }

        $parsedPath = parse_url($application->resume_path, PHP_URL_PATH) ?: $application->resume_path;
        $cleanFilename = basename($parsedPath);

        $localPath = storage_path('app/public/resumes/'.$cleanFilename);
        $portalPath = 'C:/xampp/htdocs/create-job-portal/storage/app/public/resumes/'.$cleanFilename;

        $targetPath = null;
        if (file_exists($localPath)) {
            $targetPath = $localPath;
        } elseif (file_exists($portalPath)) {
            if (! is_dir(storage_path('app/public/resumes'))) {
                @mkdir(storage_path('app/public/resumes'), 0777, true);
            }
            @copy($portalPath, $localPath);
            $targetPath = $localPath;
        }

        if (! $targetPath) {
            abort(404, 'Resume file not found on disk.');
        }

        $download = $request->boolean('download') || $request->has('download');
        $candidateName = trim($application->first_name.'_'.$application->last_name);
        $safeName = 'Resume_'.preg_replace('/[^a-zA-Z0-9_\-]/', '_', $candidateName).'.pdf';

        if ($download) {
            return response()->download($targetPath, $safeName, [
                'Content-Type' => 'application/pdf',
            ]);
        }

        return response()->file($targetPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
        ]);
    }

    /**
     * Download or preview candidate additional document or resume.
     */
    public function downloadDocument(Request $request, int $id)
    {
        $type = $request->query('type', 'additional');

        $company = null;
        try {
            $company = $this->resolveCompany($request);
        } catch (\Throwable $e) {
            $companyId = $request->header('X-Company-Id') ?? $request->query('company_id');
            if ($companyId) {
                $company = Company::find($companyId);
            }
            if (! $company) {
                $company = Company::first();
            }
            if ($company) {
                $company->makeCurrent();
            }
        }

        $application = null;
        try {
            $application = $this->jobApplicationService->getById($company, $id);
        } catch (\Throwable $e) {
            $application = JobApplication::with('documents')->find($id);
        }

        if (! $application) {
            abort(404, 'Job application not found.');
        }

        $doc = $application->documents->firstWhere('document_type', $type);
        $filePath = $doc?->file_path ?? ($type === 'resume' ? $application->resume_path : null);

        if (! $filePath) {
            abort(404, ucfirst($type).' document not available for this candidate.');
        }

        $parsedPath = parse_url($filePath, PHP_URL_PATH) ?: $filePath;
        $cleanFilename = basename($parsedPath);

        $folder = $type === 'resume' ? 'resumes' : 'documents';
        $localPath = storage_path("app/public/{$folder}/".$cleanFilename);
        $portalPath = "C:/xampp/htdocs/create-job-portal/storage/app/public/{$folder}/".$cleanFilename;

        $targetPath = null;
        if (file_exists($localPath)) {
            $targetPath = $localPath;
        } elseif (file_exists($portalPath)) {
            if (! is_dir(storage_path("app/public/{$folder}"))) {
                @mkdir(storage_path("app/public/{$folder}"), 0777, true);
            }
            @copy($portalPath, $localPath);
            $targetPath = $localPath;
        }

        if (! $targetPath) {
            if (filter_var($filePath, FILTER_VALIDATE_URL) && ! str_contains($filePath, '127.0.0.1') && ! str_contains($filePath, 'localhost')) {
                return redirect()->away($filePath);
            }
            abort(404, 'Document file not found on disk.');
        }

        $download = $request->boolean('download') || $request->has('download');
        $safeName = $doc?->original_name ?: $cleanFilename;

        if ($download) {
            return response()->download($targetPath, $safeName);
        }

        return response()->file($targetPath, [
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
        ]);
    }

    /**
     * Synchronize candidate documents into the tenant job_application_documents table.
     */
    protected function syncDocuments(
        JobApplication $application,
        ?string $resumePath,
        ?string $resumeOriginalName,
        ?string $resumeMime,
        ?int $resumeSize,
        ?string $additionalPath,
        ?string $additionalOriginalName,
        ?string $additionalMime,
        ?int $additionalSize,
        bool $clearAdditional = false
    ): void {
        try {
            // 1. Resume Document
            if (! empty($resumePath)) {
                $origName = $resumeOriginalName ?: basename(parse_url($resumePath, PHP_URL_PATH) ?: 'Resume.pdf');
                JobApplicationDocument::updateOrCreate(
                    [
                        'job_application_id' => $application->id,
                        'document_type' => 'resume',
                    ],
                    [
                        'original_name' => $origName,
                        'file_path' => $resumePath,
                        'mime_type' => $resumeMime ?: 'application/pdf',
                        'file_size' => $resumeSize,
                    ]
                );
            }

            // 2. Additional Document
            if ($clearAdditional) {
                JobApplicationDocument::where('job_application_id', $application->id)
                    ->where('document_type', 'additional')
                    ->delete();
            } elseif (! empty($additionalPath)) {
                $origName = $additionalOriginalName ?: basename(parse_url($additionalPath, PHP_URL_PATH) ?: 'Additional_Document.pdf');
                JobApplicationDocument::updateOrCreate(
                    [
                        'job_application_id' => $application->id,
                        'document_type' => 'additional',
                    ],
                    [
                        'original_name' => $origName,
                        'file_path' => $additionalPath,
                        'mime_type' => $additionalMime ?: 'application/pdf',
                        'file_size' => $additionalSize,
                    ]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to sync job application documents: '.$e->getMessage());
        }
    }
}
