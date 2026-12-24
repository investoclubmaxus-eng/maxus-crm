<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\CandidateOfferLetterResponseRequest;
use App\Models\Company;
use App\Services\CompanyRealEstate\CandidateOfferLetterService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CandidateOfferLetterResponseController extends Controller
{
    public function __construct(
        private CandidateOfferLetterService $offerLetterService
    ) {}

    public function show(Request $request, int $company, string $token): View
    {
        $companyModel = Company::query()->findOrFail($company);
        $context = $this->offerLetterService->responseContext($companyModel, $token);
        $decision = $request->query('decision');

        return view('company-realEstate.candidate-offer-letter-response', [
            ...$context,
            'decision' => in_array($decision, ['accepted', 'declined'], true) ? $decision : null,
            'notice' => null,
        ]);
    }

    public function store(
        CandidateOfferLetterResponseRequest $request,
        int $company,
        string $token
    ): View {
        $companyModel = Company::query()->findOrFail($company);
        $result = $this->offerLetterService->respond(
            $companyModel,
            $token,
            $request->validated('decision'),
            $request->validated('remarks'),
            $request->ip()
        );
        $context = $this->offerLetterService->responseContext($companyModel, $token);

        return view('company-realEstate.candidate-offer-letter-response', [
            ...$context,
            'decision' => null,
            'notice' => $result['status'] === 'acceptance_expired'
                ? 'This offer response link has expired. Please contact the company.'
                : 'Your offer response has been recorded.',
        ]);
    }
}
