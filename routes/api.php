<?php

use App\Http\Controllers\CompanyRealEstate\BranchController;
use App\Http\Controllers\CompanyRealEstate\CandidateController;
use App\Http\Controllers\CompanyRealEstate\DepartmentController;
use App\Http\Controllers\CompanyRealEstate\DesignationController;
use App\Http\Controllers\CompanyRealEstate\EmployeeAuthController;
use App\Http\Controllers\CompanyRealEstate\EmployeeCodeSettingsController;
use App\Http\Controllers\CompanyRealEstate\GradeController;
use App\Http\Controllers\CompanyRealEstate\HiringWorkflowController;
use App\Http\Controllers\CompanyRealEstate\InterviewScheduleController;
use App\Http\Controllers\CompanyRealEstate\JobApplicationController;
use App\Http\Controllers\CompanyRealEstate\OfferLetterTemplateController;
use App\Http\Controllers\CompanyRealEstate\SubAdminController;
use App\Http\Controllers\Superadmin\Admin\AdminController;
use App\Http\Controllers\Superadmin\Auth\AuthController;
use App\Http\Controllers\Superadmin\Auth\PasswordController;
use App\Http\Controllers\Superadmin\Company\CompanyController;
use App\Http\Controllers\Superadmin\Settings\SuperadminSettingController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->name('auth.login');
Route::middleware('employee.tenant')->prefix('employee')->group(function (): void {
    Route::post('/login', [EmployeeAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('employee.login');

    Route::middleware('employee.auth')->group(function (): void {
        Route::post('/change-password', [EmployeeAuthController::class, 'changePassword'])
            ->middleware('throttle:employee-password-change')
            ->name('employee.password.change');
        Route::middleware('employee.password.changed')->group(function (): void {
            Route::get('/me', [EmployeeAuthController::class, 'me'])->name('employee.me');
        });
        Route::post('/logout', [EmployeeAuthController::class, 'logout'])->name('employee.logout');
    });
});
Route::get('/login-settings', [AuthController::class, 'loginSettings'])->name('auth.login-settings');
Route::post('/login/2fa', [AuthController::class, 'verifyLoginTwoFactor'])->name('auth.login.2fa');
Route::post('/select-company', [AuthController::class, 'selectCompany'])->name('auth.select-company');
Route::middleware('throttle:forgot-password')->post('/forgot-password', [PasswordController::class, 'forgot'])->name('auth.forgot-password');
Route::post('/admin-invitations/validate', [PasswordController::class, 'validateInvitation'])->middleware('throttle:10,1');
Route::post('/reset-password', [PasswordController::class, 'reset'])->name('auth.reset-password');

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class,  'logout'])->name('auth.logout');
    Route::get('/user', [AuthController::class, 'user'])->name('auth.user');
    Route::get('/profile/activity-logs', [AuthController::class, 'activities'])->name('auth.activities');
    Route::match(['put', 'post'], '/superadmin/profile', [AuthController::class, 'update'])->name('auth.profile.update');
    Route::put('/superadmin/password', [AuthController::class, 'updatePassword'])->name('auth.password.update');

    // =====================================================
    // Company Management
    // =====================================================

    Route::get('/superadmin/companies-details', [CompanyController::class, 'index'])->name('superadmin.companies.details');
    Route::post('/superadmin/companies-create', [CompanyController::class, 'store'])->name('superadmin.companies.create');
    Route::get('/superadmin/companies/{company}', [CompanyController::class, 'show'])->name('superadmin.companies.show');
    Route::put('/superadmin/companies-update/{company}', [CompanyController::class, 'update'])->name('superadmin.companies.update');
    Route::patch('/superadmin/companies-status/{company}', [CompanyController::class, 'updateStatus'])->name('superadmin.companies.status');
    Route::delete('/superadmin/companies-delete/{company}', [CompanyController::class, 'destroy'])->name('superadmin.companies.delete');
});

// setting module
Route::get('/superadmin/settings/general', [SuperadminSettingController::class, 'generalShow']);
Route::middleware('auth:sanctum', 'security.session')
    ->prefix('superadmin/settings')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | General Settings
        |--------------------------------------------------------------------------
        */

        Route::post('/general', [SuperadminSettingController::class, 'generalUpdate']);

        Route::delete('/general/logo', [SuperadminSettingController::class, 'generalDeleteLogo']);

        Route::delete('/general/login-logo', [SuperadminSettingController::class, 'generalDeleteLoginLogo']);

        Route::delete('/general/favicon', [SuperadminSettingController::class, 'generalDeleteFavicon']);

        // date & time settings
        Route::get('/date-time', [SuperadminSettingController::class, 'dateTimeShow']);
        Route::put('/date-time-update', [SuperadminSettingController::class, 'dateTimeUpdate']);

        // =====================================================
        // Maintenance Settings
        // =====================================================

        // Get maintenance settings
        Route::get('/maintenance', [SuperadminSettingController::class, 'maintenanceShow']);
        // Update maintenance settings
        Route::put('/maintenance-update', [SuperadminSettingController::class, 'maintenanceUpdate']);
        // Enable maintenance mode
        Route::post('/maintenance/enable', [SuperadminSettingController::class, 'maintenanceEnable']);
        // Disable maintenance mode
        Route::post('/maintenance/disable', [SuperadminSettingController::class, 'maintenanceDisable']);

        // =====================================================
        // Cache Management
        // =====================================================

        // Clear application cache
        Route::post('/maintenance/cache/application', [SuperadminSettingController::class, 'maintenanceClearApplicationCache']);

        // Clear configuration cache
        Route::post('/maintenance/cache/configuration', [SuperadminSettingController::class, 'maintenanceClearConfigurationCache']);

        // Clear route and view cache
        Route::post('/maintenance/cache/route-view', [SuperadminSettingController::class, 'maintenanceClearRouteViewCache']);

        // Clear all cache
        Route::post('/maintenance/cache/all', [SuperadminSettingController::class, 'maintenanceClearAllCache']);

        // =====================================================
        // System Cleanup
        // =====================================================

        // Remove old application logs
        Route::post('/maintenance/cleanup/logs', [SuperadminSettingController::class, 'maintenanceCleanupOldLogs']);

        // Clear failed queue jobs
        Route::post('/maintenance/cleanup/failed-jobs', [SuperadminSettingController::class, 'maintenanceClearFailedJobs']);

        // =====================================================
        // System Health
        // =====================================================

        Route::get('/maintenance/health', [SuperadminSettingController::class, 'maintenanceHealth']);

        // =====================================================
        // Security Settings
        // =====================================================

        Route::get('/security', [SuperadminSettingController::class, 'securityShow']);

        Route::put('/security-update', [SuperadminSettingController::class, 'securityUpdate']);

        // 2FA auth
        Route::post('/2fa/setup', [AuthController::class, 'setupTwoFactor'])->name('auth.2fa.setup');
        Route::post('/2fa/confirm', [AuthController::class, 'confirmTwoFactor'])->name('auth.2fa.confirm');

        // file storage settings

        Route::get('/file-storage', [SuperadminSettingController::class, 'fileStorage']);

        Route::put('/file-storage-update', [SuperadminSettingController::class, 'updateFileStorage']);

        Route::post('/file-storage/test', [SuperadminSettingController::class, 'testFileStorage']);

        // email smtp settings

        Route::get('/email-smtp', [SuperadminSettingController::class, 'emailSmtp']);

        Route::put('/email-smtp-update', [SuperadminSettingController::class, 'updateEmailSmtp']);

        Route::post('/email-smtp/test', [SuperadminSettingController::class, 'testEmailSmtp']);

        // Email Draft Format

        Route::get('/email-templates', [SuperadminSettingController::class, 'emailTemplates']);

        Route::get('/email-templates/{id}', [SuperadminSettingController::class, 'showEmailTemplate']);

        Route::post('/email-templates', [SuperadminSettingController::class, 'createEmailTemplate']);

        Route::put('/email-templates/{id}', [SuperadminSettingController::class, 'updateEmailTemplate']);

        Route::patch('/email-templates/{id}/toggle', [SuperadminSettingController::class, 'toggleEmailTemplate']);

        Route::delete('/email-templates/{id}', [SuperadminSettingController::class, 'deleteEmailTemplate']);

        Route::post('/email-templates/{id}/test', [SuperadminSettingController::class, 'testEmailTemplate']);

    });

// Admin Management Routes
Route::middleware(['auth:sanctum', 'super.admin'])->prefix('superadmin')->group(function () {

    // Admin Management
    Route::get('/admins', [AdminController::class, 'index']);

    Route::get('/admins/available-companies', [AdminController::class, 'availableCompanies']);

    Route::post('/admins-store', [AdminController::class, 'store']);

    Route::get('/admins-details/{admin}', [AdminController::class, 'show']);

    Route::put('/admins-update/{admin}', [AdminController::class, 'update']);

    Route::post('/admins/{admin}/invitation', [AdminController::class, 'sendInvitation']);

    Route::patch('/admins-status/{admin}/status', [AdminController::class, 'updateStatus']);

    Route::delete('/admins-destroy/{admin}', [AdminController::class, 'destroy']);

    // Admin Company Access

    Route::get('/admins-find/{admin}/companies', [AdminController::class, 'companies']);

    Route::post('/admins-grant-access/{admin}/companies', [AdminController::class, 'grantCompanyAccess']);

    Route::put('/admins-update-access/{admin}/companies/{company}', [AdminController::class, 'updateCompanyAccess']);

    Route::delete('/admins-revoke-access/{admin}/companies/{company}', [AdminController::class, 'revokeCompanyAccess']);

    Route::patch('/admins-set-default/{admin}/companies/{company}/default', [AdminController::class, 'setDefaultCompany']);

});

// Hiring Process candidate resume & document direct view/download routes
Route::get('/company/hiring-process/applications-resume/{id}', [JobApplicationController::class, 'downloadResume'])->name('company.hiring-process.applications.resume');
Route::get('/company/hiring-process/applications-document/{id}', [JobApplicationController::class, 'downloadDocument'])->name('company.hiring-process.applications.document');

// Company Real Estate / Tenant Branches Routes
Route::middleware('auth:sanctum')->prefix('company')->group(function () {
    Route::get('/employee-code-settings', [EmployeeCodeSettingsController::class, 'show'])
        ->name('company.employee-code-settings.show');
    Route::put('/employee-code-settings', [EmployeeCodeSettingsController::class, 'update'])
        ->name('company.employee-code-settings.update');

    // Candidate Management
    Route::get('/employees', [CandidateController::class, 'employees'])->name('company.employees.index');
    Route::get('/employees/{employeeId}', [CandidateController::class, 'employeeDetails'])->name('company.employees.show');
    Route::patch('/employees/{employeeId}/status', [CandidateController::class, 'updateEmployeeStatus'])->name('company.employees.status');
    Route::post('/employees/{employeeId}/approval/send-otp', [CandidateController::class, 'sendEmployeeApprovalOtp'])->name('company.employees.approval.send-otp');
    Route::post('/employees/{employeeId}/approval/verify', [CandidateController::class, 'verifyEmployeeApprovalOtp'])->name('company.employees.approval.verify');
    Route::post('/employees/{employeeId}/documents/additional', [CandidateController::class, 'uploadEmployeeAdditionalDocument'])->name('company.employees.documents.additional');
    Route::delete('/employees/{employeeId}/documents/{documentId}', [CandidateController::class, 'deleteEmployeeDocument'])->name('company.employees.documents.delete');
    Route::patch('/employees/{employeeId}', [CandidateController::class, 'updateEmployeeDetails'])->name('company.employees.update');
    Route::get('/employees/{employeeId}/documents/{documentId}/{action}', [CandidateController::class, 'employeeDocument'])
        ->whereIn('action', ['view', 'download'])
        ->name('company.employees.documents');
    Route::get('/candidates', [CandidateController::class, 'index'])->name('company.candidates.index');
    Route::get('/candidates/offers/{offerLetterId}/create', [CandidateController::class, 'createContext'])->name('company.candidates.create');
    Route::get('/candidates/offers/{offerLetterId}/offer-letter/{action}', [CandidateController::class, 'offerPdfForOffer'])
        ->whereIn('action', ['view', 'download'])
        ->name('company.candidates.offer-letter.for-offer');
    Route::post('/candidates', [CandidateController::class, 'store'])->name('company.candidates.store');
    Route::patch('/candidates/{candidateId}', [CandidateController::class, 'update'])->name('company.candidates.update');
    Route::get('/candidates/{candidateId}', [CandidateController::class, 'show'])->name('company.candidates.show');
    Route::get('/candidates/{candidateId}/offer-letter/{action}', [CandidateController::class, 'offerPdf'])
        ->whereIn('action', ['view', 'download'])
        ->name('company.candidates.offer-letter');
    // Branches APIs
    Route::get('/branches', [BranchController::class, 'index'])->name('company.branches.index');
    Route::post('/branches-store', [BranchController::class, 'store'])->name('company.branches.store');
    Route::get('/branches-show/{id}', [BranchController::class, 'show'])->name('company.branches.show');
    Route::put('/branches-update/{id}', [BranchController::class, 'update'])->name('company.branches.update');
    Route::patch('/branches-status/{id}', [BranchController::class, 'updateStatus'])->name('company.branches.status');
    Route::delete('/branches-destroy/{id}', [BranchController::class, 'destroy'])->name('company.branches.destroy');

    // Sub Admin APIs
    Route::get('/sub-admins', [SubAdminController::class, 'index'])->name('company.sub-admins.index');
    Route::get('/sub-admins-companies/available-companies', [SubAdminController::class, 'availableCompanies'])->name('company.sub-admins.available-companies');
    Route::post('/sub-admins-store', [SubAdminController::class, 'store'])->name('company.sub-admins.store');
    Route::get('/sub-admins-show/{subAdmin}', [SubAdminController::class, 'show'])->name('company.sub-admins.show');
    Route::get('/sub-admins/{subAdmin}', [SubAdminController::class, 'show']);
    Route::put('/sub-admins-update/{subAdmin}', [SubAdminController::class, 'update'])->name('company.sub-admins.update');
    Route::put('/sub-admins/{subAdmin}', [SubAdminController::class, 'update']);
    Route::patch('/sub-admins-status/{subAdmin}', [SubAdminController::class, 'updateStatus'])->name('company.sub-admins.status');
    Route::get('/sub-admins/{subAdmin}/branch-access', [SubAdminController::class, 'branchAccess'])->name('company.sub-admins.branch-access');
    Route::put('/sub-admins-access-update/{subAdmin}/branch-access', [SubAdminController::class, 'updateBranchAccess'])->name('company.sub-admins.branch-access.update');
    Route::delete('/sub-admins-destroy/{subAdmin}', [SubAdminController::class, 'destroy'])->name('company.sub-admins.destroy');
    Route::delete('/sub-admins/{subAdmin}', [SubAdminController::class, 'destroy']);
    Route::post('/sub-admins/{subAdmin}/send-invitation', [SubAdminController::class, 'sendInvitation'])->name('company.sub-admins.send-invitation');

    // Department APIs
    Route::get('/departments', [DepartmentController::class, 'index'])->name('company.departments.index');
    Route::get('/departments/next-code', [DepartmentController::class, 'nextCode'])->name('company.departments.next-code');
    Route::post('/departments-store', [DepartmentController::class, 'store'])->name('company.departments.store');
    Route::get('/departments-show/{id}', [DepartmentController::class, 'show'])->name('company.departments.show');
    Route::put('/departments-update/{id}', [DepartmentController::class, 'update'])->name('company.departments.update');
    Route::patch('/departments-status/{id}', [DepartmentController::class, 'updateStatus'])->name('company.departments.status');
    Route::delete('/departments-destroy/{id}', [DepartmentController::class, 'destroy'])->name('company.departments.destroy');

    // Designation APIs
    Route::get('/designations', [DesignationController::class, 'index'])->name('company.designations.index');
    Route::get('/designations/next-code', [DesignationController::class, 'nextCode'])->name('company.designations.next-code');
    Route::post('/designations-store', [DesignationController::class, 'store'])->name('company.designations.store');
    Route::get('/designations-show/{id}', [DesignationController::class, 'show'])->name('company.designations.show');
    Route::put('/designations-update/{id}', [DesignationController::class, 'update'])->name('company.designations.update');
    Route::patch('/designations-status/{id}', [DesignationController::class, 'updateStatus'])->name('company.designations.status');
    Route::delete('/designations-destroy/{id}', [DesignationController::class, 'destroy'])->name('company.designations.destroy');

    // Grade APIs
    Route::get('/grades', [GradeController::class, 'index'])->name('company.grades.index');
    Route::get('/grades/next-code', [GradeController::class, 'nextCode'])->name('company.grades.next-code');
    Route::post('/grades-store', [GradeController::class, 'store'])->name('company.grades.store');
    Route::get('/grades-show/{id}', [GradeController::class, 'show'])->name('company.grades.show');
    Route::put('/grades-update/{id}', [GradeController::class, 'update'])->name('company.grades.update');
    Route::patch('/grades-status/{id}', [GradeController::class, 'updateStatus'])->name('company.grades.status');
    Route::delete('/grades-destroy/{id}', [GradeController::class, 'destroy'])->name('company.grades.destroy');

    // Hiring Process - Job Applications APIs
    Route::get('/hiring-process/applications', [JobApplicationController::class, 'index'])->name('company.hiring-process.applications.index');
    Route::get('/hiring-process/applications/stats', [JobApplicationController::class, 'stats'])->name('company.hiring-process.applications.stats');
    Route::get('/hiring-process/applications/next-code', [JobApplicationController::class, 'nextCode'])->name('company.hiring-process.applications.next-code');
    Route::post('/hiring-process/applications-store', [JobApplicationController::class, 'store'])->name('company.hiring-process.applications.store');
    Route::get('/hiring-process/applications-show/{id}', [JobApplicationController::class, 'show'])->name('company.hiring-process.applications.show');
    Route::match(['put', 'post'], '/hiring-process/applications-update/{id}', [JobApplicationController::class, 'update'])->name('company.hiring-process.applications.update');
    Route::patch('/hiring-process/applications-status/{id}', [JobApplicationController::class, 'updateStatus'])->name('company.hiring-process.applications.status');
    Route::delete('/hiring-process/applications-destroy/{id}', [JobApplicationController::class, 'destroy'])->name('company.hiring-process.applications.destroy');

    // Hiring Process - Offer Letter Template Management
    Route::get('/hiring-process/offer-letter-templates', [OfferLetterTemplateController::class, 'index'])
        ->name('company.hiring-process.offer-letter-templates.index');
    Route::post('/hiring-process/offer-letter-templates', [OfferLetterTemplateController::class, 'store'])
        ->name('company.hiring-process.offer-letter-templates.store');
    Route::get('/hiring-process/offer-letter-templates/{templateId}', [OfferLetterTemplateController::class, 'show'])
        ->whereNumber('templateId')
        ->name('company.hiring-process.offer-letter-templates.show');
    Route::put('/hiring-process/offer-letter-templates/{templateId}', [OfferLetterTemplateController::class, 'update'])
        ->whereNumber('templateId')
        ->name('company.hiring-process.offer-letter-templates.update');
    Route::patch('/hiring-process/offer-letter-templates/{templateId}/status', [OfferLetterTemplateController::class, 'updateStatus'])
        ->whereNumber('templateId')
        ->name('company.hiring-process.offer-letter-templates.status');
    Route::get('/hiring-process/offer-letter-templates/{templateId}/history', [OfferLetterTemplateController::class, 'history'])
        ->whereNumber('templateId')
        ->name('company.hiring-process.offer-letter-templates.history');
    Route::get('/hiring-process/offer-letter-templates/{templateId}/sample-pdf', [OfferLetterTemplateController::class, 'samplePdf'])
        ->whereNumber('templateId')
        ->name('company.hiring-process.offer-letter-templates.sample-pdf');

    // Hiring Process - Background Verification
    Route::get('/hiring-process/bgv', [HiringWorkflowController::class, 'bgvIndex'])->name('company.hiring-process.bgv.index');
    Route::get('/hiring-process/bgv/{caseId}', [HiringWorkflowController::class, 'bgvShow'])->name('company.hiring-process.bgv.show');
    Route::patch('/hiring-process/bgv/{caseId}/status', [HiringWorkflowController::class, 'updateBgvStatus'])->name('company.hiring-process.bgv.status');
    Route::post('/hiring-process/bgv/{caseId}/senior-hr-permission', [HiringWorkflowController::class, 'requestSeniorHrBgvPermission'])->name('company.hiring-process.bgv.senior-hr-permission');
    Route::post('/hiring-process/bgv/{caseId}/document-requests', [HiringWorkflowController::class, 'requestBgvDocuments'])->name('company.hiring-process.bgv.document-requests.store');
    Route::patch('/hiring-process/bgv/{caseId}/checks/{checkId}', [HiringWorkflowController::class, 'updateBgvCheckStatus'])->name('company.hiring-process.bgv.checks.status');
    Route::patch('/hiring-process/bgv/{caseId}/documents/{documentId}/verification', [HiringWorkflowController::class, 'reviewBgvDocument'])->name('company.hiring-process.bgv.documents.verification');
    Route::post('/hiring-process/bgv/approvals/{approvalId}/resend-loi', [HiringWorkflowController::class, 'resendBgvLoi'])->name('company.hiring-process.bgv.approvals.resend-loi');
    Route::get('/hiring-process/bgv/approvals/{approvalId}/offer-letter/preview', [HiringWorkflowController::class, 'previewBgvOfferLetter'])->name('company.hiring-process.bgv.approvals.offer-letter.preview');
    Route::post('/hiring-process/bgv/approvals/{approvalId}/offer-letter/send', [HiringWorkflowController::class, 'sendBgvOfferLetter'])->name('company.hiring-process.bgv.approvals.offer-letter.send');
    Route::post('/hiring-process/bgv/approvals/{approvalId}/offer-letter/resend', [HiringWorkflowController::class, 'resendBgvOfferLetter'])->name('company.hiring-process.bgv.approvals.offer-letter.resend');
    Route::get('/hiring-process/bgv/approvals/{approvalId}/offer-letter/history', [HiringWorkflowController::class, 'bgvOfferLetterHistory'])
        ->whereNumber('approvalId')
        ->name('company.hiring-process.bgv.approvals.offer-letter.history');
    Route::get('/hiring-process/bgv/approvals/{approvalId}/offer-letter/{offerLetterId}/view', [HiringWorkflowController::class, 'viewBgvOfferLetterPdf'])
        ->whereNumber(['approvalId', 'offerLetterId'])
        ->name('company.hiring-process.bgv.approvals.offer-letter.view');
    Route::get('/hiring-process/bgv/approvals/{approvalId}/offer-letter/{offerLetterId}/download', [HiringWorkflowController::class, 'downloadBgvOfferLetterPdf'])
        ->whereNumber(['approvalId', 'offerLetterId'])
        ->name('company.hiring-process.bgv.approvals.offer-letter.download');

    // Hiring Process - Interview Schedules & Evaluations APIs
    Route::get('/hiring-process/interviews', [InterviewScheduleController::class, 'index'])->name('company.hiring-process.interviews.index');
    Route::get('/hiring-process/interviews/stats', [InterviewScheduleController::class, 'stats'])->name('company.hiring-process.interviews.stats');
    Route::get('/hiring-process/interviews/next-code', [InterviewScheduleController::class, 'nextCode'])->name('company.hiring-process.interviews.next-code');
    Route::get('/hiring-process/interviews/dossier/{applicationId}', [InterviewScheduleController::class, 'candidateDossier'])->name('company.hiring-process.interviews.dossier');
    Route::get('/hiring-process/interviews/{id}', [InterviewScheduleController::class, 'show'])->name('company.hiring-process.interviews.show');
    Route::post('/hiring-process/interviews-store', [InterviewScheduleController::class, 'store'])->name('company.hiring-process.interviews.store');
    Route::post('/hiring-process/interviews/auto-schedule/{applicationId}', [InterviewScheduleController::class, 'autoScheduleFirstRound'])->name('company.hiring-process.interviews.auto-schedule');
    Route::post('/hiring-process/interviews-reschedule/{id}', [InterviewScheduleController::class, 'reschedule'])->name('company.hiring-process.interviews.reschedule');
    Route::get('/hiring-process/interviews/{id}/hr-evaluation', [InterviewScheduleController::class, 'hrEvaluation'])->name('company.hiring-process.interviews.hr-evaluation.show');
    Route::post('/hiring-process/interviews/{id}/hr-evaluation', [InterviewScheduleController::class, 'submitHrEvaluation'])->name('company.hiring-process.interviews.hr-evaluation.store');
    Route::get('/hiring-process/interviews/{id}/management-evaluation', [HiringWorkflowController::class, 'managementEvaluation'])->name('company.hiring-process.interviews.management-evaluation.show');
    Route::post('/hiring-process/interviews/{id}/management-evaluation', [HiringWorkflowController::class, 'submitManagementEvaluation'])->name('company.hiring-process.interviews.management-evaluation.store');
    Route::post('/hiring-process/interviews-evaluate', [InterviewScheduleController::class, 'evaluate'])->name('company.hiring-process.interviews.evaluate');
    Route::get('/hiring-process/applications/{applicationId}/loi-history', [HiringWorkflowController::class, 'loiHistory'])->name('company.hiring-process.loi-history');
    Route::post('/hiring-process/applications/{applicationId}/loi-permission', [HiringWorkflowController::class, 'storeLoiPermission'])->name('company.hiring-process.loi-permission.store');
    Route::get('/hiring-process/applications/{applicationId}/loi-approvals/{approvalId}/preview', [HiringWorkflowController::class, 'previewFinalOffer'])->name('company.hiring-process.loi-approvals.preview');
    Route::post('/hiring-process/applications/{applicationId}/loi-approvals/{approvalId}/send', [HiringWorkflowController::class, 'sendFinalOffer'])->name('company.hiring-process.loi-approvals.send');
    Route::patch('/hiring-process/applications/{applicationId}/documents/{documentId}/verification', [HiringWorkflowController::class, 'verifyCandidateDocument'])->name('company.hiring-process.documents.verify');
    Route::get('/hiring-process/documents/{documentId}/download', [HiringWorkflowController::class, 'downloadCandidateDocument'])->name('company.hiring-process.documents.download');
    Route::patch('/hiring-process/applications/{applicationId}/loi-submissions/{submissionId}/identity-verification', [HiringWorkflowController::class, 'reviewCandidateIdentityDocument'])->name('company.hiring-process.loi-submissions.identity-verification');
    Route::get('/hiring-process/applications/{applicationId}/loi-submissions/{submissionId}/documents/{documentId}/download', [HiringWorkflowController::class, 'downloadCandidateLoiDocument'])->name('company.hiring-process.loi-submissions.documents.download');
});

Route::middleware('throttle:10,1')->group(function (): void {
    Route::get('/hiring-process/loi-approvals/{token}', [HiringWorkflowController::class, 'showLoiApproval'])
        ->name('company.hiring-process.loi-approvals.show');
    Route::post('/hiring-process/loi-approvals/respond', [HiringWorkflowController::class, 'respondLoiApproval'])
        ->name('company.hiring-process.loi-approvals.respond');
});

Route::get('/technical-evaluations/{reference}', [InterviewScheduleController::class, 'technicalEvaluationLink'])
    ->where('reference', '[A-Za-z0-9_-]+')
    ->name('api.interviews.technical-evaluations.show');
Route::get('/technical-evaluations/{company}/{schedule}', [InterviewScheduleController::class, 'legacyTechnicalEvaluationLink'])
    ->whereNumber(['company', 'schedule'])
    ->name('api.interviews.technical-evaluations.legacy');
Route::post('/technical-evaluations/{reference}', [InterviewScheduleController::class, 'submitTechnicalEvaluation'])
    ->middleware(['signed', 'throttle:10,1'])
    ->where('reference', '[A-Za-z0-9_-]+')
    ->name('api.interviews.technical-evaluations.store');
Route::get('/management-evaluations/{reference}', [HiringWorkflowController::class, 'managementEvaluationLink'])
    ->middleware(['signed', 'throttle:60,1'])
    ->where('reference', '[A-Za-z0-9_-]+')
    ->name('api.interviews.management-evaluations');
Route::post('/management-evaluations/{reference}', [HiringWorkflowController::class, 'managementEvaluationLink'])
    ->middleware(['signed', 'throttle:10,1'])
    ->where('reference', '[A-Za-z0-9_-]+')
    ->name('api.interviews.management-evaluations.submit');
