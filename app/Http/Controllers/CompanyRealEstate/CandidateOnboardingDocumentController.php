<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\CandidateOnboardingDocumentRequest;
use App\Services\CompanyRealEstate\HiringWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CandidateOnboardingDocumentController extends Controller
{
    public function __construct(
        private HiringWorkflowService $hiringWorkflowService
    ) {}

    public function show(int $company, int $approval, string $token): View
    {
        $context = $this->hiringWorkflowService->candidateUploadContext($company, $approval, $token);
        $routeParameters = [
            'company' => $company,
            'approval' => $approval,
            'token' => $token,
        ];

        return view('candidate-onboarding-upload', [
            'company' => $context['company'],
            'application' => $context['application'],
            'approval' => $context['approval'],
            'requiredDocuments' => $context['required_documents'],
            'uploadUrl' => URL::temporarySignedRoute(
                'candidate-onboarding.store',
                $context['approval']->document_upload_token_expires_at,
                $routeParameters
            ),
            'uploadedDocuments' => $context['application']->documents
                ->where('source_system', 'candidate-onboarding')
                ->values(),
        ]);
    }

    public function store(
        CandidateOnboardingDocumentRequest $request,
        int $company,
        int $approval,
        string $token
    ): RedirectResponse {
        $context = $this->hiringWorkflowService->candidateUploadContext($company, $approval, $token);
        $validated = $request->validated();
        $document = $this->hiringWorkflowService->storeCandidateDocument(
            $context,
            Str::slug($validated['document_type']),
            $validated['document']
        );

        return redirect()->to(URL::temporarySignedRoute(
            'candidate-onboarding.show',
            $context['approval']->document_upload_token_expires_at,
            [
                'company' => $company,
                'approval' => $approval,
                'token' => $token,
            ]
        ))->with('uploaded_document_name', $document->original_name);
    }
}
