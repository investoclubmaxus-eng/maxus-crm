<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CandidateOnboardingLinkExpiredException extends HttpException
{
    public function __construct(
        public readonly ?string $companyName = null,
        public readonly ?CarbonInterface $expiredAt = null,
        public readonly ?string $hrContactEmail = null,
        string $message = 'The candidate document upload link has expired.'
    ) {
        parent::__construct(410, $message);
    }

    public function render(Request $request): JsonResponse|Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'code' => 'candidate_upload_link_expired',
                'message' => $this->getMessage(),
                'expired_at' => $this->expiredAt?->toIso8601String(),
            ], 410)->header('Cache-Control', 'no-store, private');
        }

        return response()->view('candidate-onboarding-link-expired', [
            'companyName' => $this->companyName,
            'expiredAt' => $this->expiredAt,
            'hrContactEmail' => $this->hrContactEmail,
            'message' => $this->getMessage(),
        ], 410)->header('Cache-Control', 'no-store, private');
    }
}
