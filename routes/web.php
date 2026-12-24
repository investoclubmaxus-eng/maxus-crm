<?php

use App\Http\Controllers\CompanyRealEstate\CandidateEmploymentFormController;
use App\Http\Controllers\CompanyRealEstate\CandidateOfferLetterResponseController;
use App\Http\Controllers\CompanyRealEstate\CandidateOnboardingDocumentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');

Route::view('/dashboard', 'app');
Route::view('/forgot-password', 'app');
Route::view('/profile', 'app');
Route::view('/profile/projects', 'app');
Route::view('/system-settings/{setting?}', 'app')->where('setting', 'general|date-time|email-smtp|file-storage|maintenance|security|email-drafts');
Route::view('/reset-password', 'app');
Route::view('/hiring-approval/action', 'app');

Route::get(
    '/candidate-offer-letter/{company}/{token}',
    [CandidateOfferLetterResponseController::class, 'show']
)->whereNumber('company')
    ->where('token', '[A-Za-z0-9]+')
    ->name('candidate-offer-letter.response.show');

Route::post(
    '/candidate-offer-letter/{company}/{token}',
    [CandidateOfferLetterResponseController::class, 'store']
)->middleware('throttle:10,1')
    ->whereNumber('company')
    ->where('token', '[A-Za-z0-9]+')
    ->name('candidate-offer-letter.response.store');

Route::get(
    '/candidate-onboarding/{company}/{approval}/{token}',
    [CandidateOnboardingDocumentController::class, 'show']
)->middleware('signed')
    ->whereNumber(['company', 'approval'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('candidate-onboarding.show');

Route::post(
    '/candidate-onboarding/{company}/{approval}/{token}',
    [CandidateOnboardingDocumentController::class, 'store']
)->middleware(['signed', 'throttle:10,1'])
    ->whereNumber(['company', 'approval'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('candidate-onboarding.store');

Route::post(
    '/candidate-onboarding/{company}/{approval}/{token}/aadhaar-ocr',
    [CandidateOnboardingDocumentController::class, 'scanAadhaarDocument']
)->middleware(['signed', 'throttle:5,1'])
    ->whereNumber(['company', 'approval'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('candidate-onboarding.aadhaar-ocr');

Route::post(
    '/candidate-onboarding/{company}/{approval}/{token}/pan-ocr',
    [CandidateOnboardingDocumentController::class, 'scanPanDocument']
)->middleware(['signed', 'throttle:5,1'])
    ->whereNumber(['company', 'approval'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('candidate-onboarding.pan-ocr');

Route::get(
    '/candidate-employment-form/{company}/{employee}/{token}',
    [CandidateEmploymentFormController::class, 'show']
)->middleware('signed')
    ->whereNumber(['company', 'employee'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('candidate-employment-form.show');

Route::post(
    '/candidate-employment-form/{company}/{employee}/{token}',
    [CandidateEmploymentFormController::class, 'store']
)->middleware(['signed', 'throttle:5,1'])
    ->whereNumber(['company', 'employee'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('candidate-employment-form.store');

/*
|--------------------------------------------------------------------------
| Company Pages (Super Admin)
|--------------------------------------------------------------------------
*/

Route::view('/companies', 'app');
Route::view('/companies/create', 'app');
Route::view('/companies/{company}', 'app');
Route::view('/companies/{company}/edit', 'app');

/*
|--------------------------------------------------------------------------
| Administrator Pages (Super Admin)
|--------------------------------------------------------------------------
*/

Route::view('/administrators', 'app');
Route::view('/administrators/create', 'app');
Route::view('/administrators/{admin}/edit', 'app')->whereNumber('admin');

/*
|--------------------------------------------------------------------------
| Company Admin Portal Pages
|--------------------------------------------------------------------------
*/

Route::view('/company', 'app');
Route::view('/company/{any}', 'app')->where('any', '.*');

/*
|--------------------------------------------------------------------------
| Resumes & Documents Direct Fallback Route
|--------------------------------------------------------------------------
| Streams candidate resume / document PDF and auto-syncs from companion create-job-portal
| if the file is not yet copied to maxus-crm local storage.
*/
Route::get('/storage/resumes/{filename}', function (string $filename) {
    $cleanFilename = basename($filename);
    $localPath = storage_path('app/public/resumes/'.$cleanFilename);

    if (file_exists($localPath)) {
        return response()->file($localPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$cleanFilename.'"',
        ]);
    }

    // Companion portal check
    $portalPath = 'C:/xampp/htdocs/create-job-portal/storage/app/public/resumes/'.$cleanFilename;
    if (file_exists($portalPath)) {
        if (! is_dir(storage_path('app/public/resumes'))) {
            @mkdir(storage_path('app/public/resumes'), 0777, true);
        }
        @copy($portalPath, $localPath);

        return response()->file($localPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$cleanFilename.'"',
        ]);
    }

    abort(404, 'Resume file not found.');
})->where('filename', '[A-Za-z0-9_\-\.]+');

Route::get('/storage/documents/{filename}', function (string $filename) {
    $cleanFilename = basename($filename);
    $localPath = storage_path('app/public/documents/'.$cleanFilename);

    if (file_exists($localPath)) {
        return response()->file($localPath);
    }

    // Companion portal check
    $portalPath = 'C:/xampp/htdocs/create-job-portal/storage/app/public/documents/'.$cleanFilename;
    if (file_exists($portalPath)) {
        if (! is_dir(storage_path('app/public/documents'))) {
            @mkdir(storage_path('app/public/documents'), 0777, true);
        }
        @copy($portalPath, $localPath);

        return response()->file($localPath);
    }

    abort(404, 'Document file not found.');
})->where('filename', '[A-Za-z0-9_\-\.]+');

/*
|--------------------------------------------------------------------------
| SPA Fallback
|--------------------------------------------------------------------------
| Ensures any refreshed SPA route returns the app blade view rather than a 404.
*/

Route::fallback(function () {
    return view('app');
});
