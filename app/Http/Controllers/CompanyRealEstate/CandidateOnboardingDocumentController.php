<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Exceptions\AadhaarOcrException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\CandidateOnboardingDocumentRequest;
use App\Http\Requests\CompanyRealEstate\CandidateOnboardingOcrRequest;
use App\Http\Requests\CompanyRealEstate\CandidateOnboardingPanOcrRequest;
use App\Services\CompanyRealEstate\CandidateIdentityOcrProofService;
use App\Services\CompanyRealEstate\HiringWorkflowService;
use App\Services\CompanyRealEstate\LocalIdentityOcrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class CandidateOnboardingDocumentController extends Controller
{
    public function __construct(
        private HiringWorkflowService $hiringWorkflowService,
        private LocalIdentityOcrService $identityOcrService,
        private CandidateIdentityOcrProofService $identityOcrProofService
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
            'approval' => $context['approval'],
            'submission' => $context['submission'],
            'requiresPreviousEmployerOfferLetter' => (float) ($context['application']->total_experience_years ?? 0) > 0,
            'aadhaarOcrUrl' => URL::temporarySignedRoute(
                'candidate-onboarding.aadhaar-ocr',
                $context['approval']->document_upload_token_expires_at,
                $routeParameters
            ),
            'panOcrUrl' => URL::temporarySignedRoute(
                'candidate-onboarding.pan-ocr',
                $context['approval']->document_upload_token_expires_at,
                $routeParameters
            ),
            'uploadUrl' => URL::temporarySignedRoute(
                'candidate-onboarding.store',
                $context['approval']->document_upload_token_expires_at,
                $routeParameters
            ),
        ]);
    }

    public function scanAadhaarDocument(
        CandidateOnboardingOcrRequest $request,
        int $company,
        int $approval,
        string $token
    ): JsonResponse {
        $context = $this->hiringWorkflowService->candidateUploadContext($company, $approval, $token);
        $submission = $context['submission'];

        if (! in_array($submission->status, ['pending', 'correction_requested'], true)) {
            abort(409, 'This form has already been submitted.');
        }

        $document = $request->file('identity_document');

        try {
            $extraction = $this->identityOcrService->extractAadhaar($document);
        } catch (AadhaarOcrException $exception) {
            $extraction = null;
            $message = $exception->getMessage();
        }

        if ($extraction === null) {
            $submission->update([
                'aadhaar_ocr_status' => 'failed',
                'aadhaar_ocr_confidence' => null,
                'aadhaar_ocr_processed_at' => now(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $message ?? 'We could not extract Aadhaar details. Upload a clearer document or request authorized manual review.',
                'data' => [
                    'status' => 'manual_review_required',
                    'proof' => $this->identityOcrProofService->issueManualReview($submission, $document, 'aadhaar'),
                ],
            ], 422);
        }

        $submission->update([
            'aadhaar_ocr_status' => 'extracted',
            'aadhaar_ocr_confidence' => $extraction['confidence'],
            'aadhaar_ocr_processed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Aadhaar details were extracted. This is not official identity verification; an authorized reviewer will still check the document.',
            'data' => [
                'name' => $extraction['name'],
                'last_four' => $extraction['last_four'],
                'masked_number' => 'XXXX XXXX '.$extraction['last_four'],
                'confidence' => $extraction['confidence'],
                'status' => 'extracted',
                'proof' => $this->identityOcrProofService->issueExtracted($submission, $document, 'aadhaar', [
                    'name' => $extraction['name'],
                    'identifier' => $extraction['last_four'],
                    'confidence' => $extraction['confidence'],
                ]),
            ],
        ]);
    }

    public function scanPanDocument(
        CandidateOnboardingPanOcrRequest $request,
        int $company,
        int $approval,
        string $token
    ): JsonResponse {
        $context = $this->hiringWorkflowService->candidateUploadContext($company, $approval, $token);
        $submission = $context['submission'];

        if (! in_array($submission->status, ['pending', 'correction_requested'], true)) {
            abort(409, 'This form has already been submitted.');
        }

        $document = $request->file('pan_document');

        try {
            $extraction = $this->identityOcrService->extractPan($document);
        } catch (AadhaarOcrException $exception) {
            $extraction = null;
            $message = $exception->getMessage();
        }

        if ($extraction === null) {
            $submission->update([
                'pan_ocr_status' => 'failed',
                'pan_ocr_confidence' => null,
                'pan_ocr_processed_at' => now(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $message ?? 'We could not extract PAN details. Upload a clearer document or request authorized manual review.',
                'data' => [
                    'status' => 'manual_review_required',
                    'proof' => $this->identityOcrProofService->issueManualReview($submission, $document, 'pan'),
                ],
            ], 422);
        }

        $submission->update([
            'pan_ocr_status' => 'extracted',
            'pan_ocr_confidence' => $extraction['confidence'],
            'pan_ocr_processed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'PAN details were extracted. An authorized reviewer will still check the document.',
            'data' => [
                'name' => $extraction['name'],
                'number' => $extraction['number'],
                'confidence' => $extraction['confidence'],
                'status' => 'extracted',
                'proof' => $this->identityOcrProofService->issueExtracted($submission, $document, 'pan', [
                    'name' => $extraction['name'],
                    'identifier' => $extraction['number'],
                    'confidence' => $extraction['confidence'],
                ]),
            ],
        ]);
    }

    public function store(
        CandidateOnboardingDocumentRequest $request,
        int $company,
        int $approval,
        string $token
    ): RedirectResponse {
        $context = $this->hiringWorkflowService->candidateUploadContext($company, $approval, $token);
        $this->hiringWorkflowService->submitCandidateDocuments(
            $context,
            $request->validated()
        );

        return redirect()->to(URL::temporarySignedRoute(
            'candidate-onboarding.show',
            $context['approval']->document_upload_token_expires_at,
            [
                'company' => $company,
                'approval' => $approval,
                'token' => $token,
            ]
        ))->with('submission_received', true);
    }
}
