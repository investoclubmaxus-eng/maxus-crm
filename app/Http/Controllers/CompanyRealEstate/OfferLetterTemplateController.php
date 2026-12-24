<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\StoreOfferLetterTemplateRequest;
use App\Http\Requests\CompanyRealEstate\UpdateOfferLetterTemplateRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyRealEstate\OfferLetterTemplateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OfferLetterTemplateController extends Controller
{
    public function __construct(private OfferLetterTemplateService $templateService) {}

    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);

        return response()->json([
            'success' => true,
            'data' => $this->templateService->index($company),
            'company_details' => $this->templateService->companyDetails($company),
        ]);
    }

    public function store(StoreOfferLetterTemplateRequest $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request);

        return response()->json([
            'success' => true,
            'message' => 'Offer letter template created.',
            'data' => $this->templateService->create(
                $company,
                $user,
                $request->validated()
            ),
        ], 201);
    }

    public function show(Request $request, int $templateId): JsonResponse
    {
        $company = $this->resolveCompany($request);

        return response()->json([
            'success' => true,
            'data' => $this->templateService->show($company, $templateId),
        ]);
    }

    public function update(
        UpdateOfferLetterTemplateRequest $request,
        int $templateId
    ): JsonResponse {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request);

        return response()->json([
            'success' => true,
            'message' => 'Offer letter template version saved.',
            'data' => $this->templateService->update(
                $company,
                $user,
                $templateId,
                $request->validated()
            ),
        ]);
    }

    public function updateStatus(Request $request, int $templateId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $company = $this->resolveCompany($request);
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => $validated['is_active']
                ? 'Offer letter template activated.'
                : 'Offer letter template deactivated.',
            'data' => $this->templateService->updateStatus(
                $company,
                $user,
                $templateId,
                (bool) $validated['is_active']
            ),
        ]);
    }

    public function history(Request $request, int $templateId): JsonResponse
    {
        $company = $this->resolveCompany($request);

        return response()->json([
            'success' => true,
            'data' => $this->templateService->history($company, $templateId),
        ]);
    }

    public function samplePdf(Request $request, int $templateId): Response
    {
        $company = $this->resolveCompany($request);
        $template = $this->templateService->show($company, $templateId);
        $version = $template['current_version'];

        if (! $version || blank($version->content_html)) {
            abort(422, 'Add letter content before downloading a sample PDF.');
        }

        $companyDetails = $this->templateService->companyDetails($company);
        $signatureImageHtml = $this->templateService->signatureImageHtml(
            $version->authorized_person_signature_path
        );
        $contentHtml = preg_replace_callback(
            '/\{\{\s*authorized_person_signature\s*\}\}/i',
            fn (array $matches): string => $signatureImageHtml,
            $this->templateService->sanitizeContentHtml($version->content_html)
        );

        $pdf = Pdf::loadView('company-realEstate.offer-letter-template-sample', [
            'version' => $version,
            'companyDetails' => $companyDetails,
            'contentHtml' => $contentHtml ?? '',
            'logoDataUri' => $this->templateService->logoDataUri($companyDetails['logo_path']),
        ])->setPaper('a4')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isPhpEnabled', false);

        $pdf->render();
        $pdf->getDomPDF()->getCanvas()->page_text(
            480,
            810,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $pdf->getDomPDF()->getFontMetrics()->getFont('helvetica', 'normal'),
            8,
            [90, 100, 116]
        );

        return $pdf->download("offer-letter-{$template['template_type']}-sample.pdf");
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }

    private function resolveCompany(Request $request): Company
    {
        $user = $this->authenticatedUser($request);
        abort_unless(in_array($user->user_type, ['Admin', 'Super Admin'], true), 403);

        $companyId = $request->header('X-Company-Id')
            ?? $request->input('company_id')
            ?? $request->query('company_id');

        if ($user->user_type === 'Super Admin') {
            $company = Company::query()
                ->where('status', 'active')
                ->when($companyId, fn ($query) => $query->whereKey($companyId))
                ->first();

            abort_unless($company, 404, 'Selected company not found or inactive.');
        } else {
            $companies = $user->companies()
                ->where('companies.status', 'active')
                ->wherePivot('status', 'active');

            if ($companyId) {
                $companies->where('companies.id', $companyId);
            } else {
                $companies->orderByDesc('company_user_access.is_default');
            }

            $company = $companies->first();
            abort_unless($company, 403, 'No active access to the selected company.');
        }

        $company->makeCurrent();

        return $company;
    }
}
