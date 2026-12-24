<?php

use App\Exceptions\CandidateOnboardingLinkExpiredException;
use App\Http\Middleware\AuthenticateEmployee;
use App\Http\Middleware\CheckSecuritySession;
use App\Http\Middleware\CheckSuperAdmin;
use App\Http\Middleware\EnsureEmployeePasswordChanged;
use App\Http\Middleware\EnsureEmployeeTenant;
use Carbon\Carbon;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\URL;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web();
        $middleware->alias([
            'security.session' => CheckSecuritySession::class,
            'super.admin' => CheckSuperAdmin::class,
            'employee.tenant' => EnsureEmployeeTenant::class,
            'employee.auth' => AuthenticateEmployee::class,
            'employee.password.changed' => EnsureEmployeePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash([
            'aadhaar_name',
            'aadhaar_last_four',
            'aadhaar_ocr_proof',
            'bank_statement_pdf_password',
            'pan_name',
            'pan_number',
            'pan_ocr_proof',
        ]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (InvalidSignatureException $exception, Request $request) {
            $isCandidateOnboardingLink = $request->is('candidate-onboarding/*');
            $isCandidateEmploymentFormLink = $request->is('candidate-employment-form/*');
            if (! $isCandidateOnboardingLink && ! $isCandidateEmploymentFormLink) {
                return null;
            }

            if (! URL::hasCorrectSignature($request) || URL::signatureHasNotExpired($request)) {
                return null;
            }

            $expires = $request->query('expires');
            $expiredAt = is_numeric($expires)
                ? Carbon::createFromTimestamp((int) $expires, config('app.timezone'))
                : null;

            if ($isCandidateEmploymentFormLink) {
                return response()->view('candidate-employment-form-expired', status: 410)
                    ->header('Cache-Control', 'no-store, private');
            }

            return (new CandidateOnboardingLinkExpiredException(expiredAt: $expiredAt))
                ->render($request);
        });
    })->create();
