<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\SubmitCandidateEmploymentFormRequest;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeCodeSetting;
use App\Models\EmployeeDocument;
use App\Models\User;
use App\Services\CompanyRealEstate\EmployeeCodeGenerator;
use App\Services\CompanyRealEstate\HiringWorkflowService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CandidateEmploymentFormController extends Controller
{
    public function show(Request $request, int $company, int $employee, string $token): Response
    {
        $companyModel = Company::query()->findOrFail($company);
        $companyModel->makeCurrent();

        $employeeModel = $this->activeEmployee($company, $employee, $token);
        $candidate = $employeeModel->candidate;
        $application = $candidate->application;
        $experienceDetails = $this->experienceDetails($candidate);
        $manager = $candidate->reporting_manager_id
            ? User::on('landlord')->find($candidate->reporting_manager_id)
            : null;
        $companyLocation = collect([
            $companyModel->address,
            $companyModel->city,
            $companyModel->state,
            $companyModel->country,
            $companyModel->postal_code,
        ])->filter()
            ->unique(fn (string $part): string => mb_strtolower(trim($part)))
            ->implode(', ');

        return response()->view('candidate-employment-form', [
            'company' => $companyModel,
            'candidate' => $candidate,
            'application' => $application,
            'manager' => $manager,
            'offer' => $candidate->offerLetter,
            'companyLocation' => $companyLocation ?: '—',
            'hasPreviousEmployment' => $experienceDetails['has_previous_employment'],
            'experienceLabel' => $experienceDetails['label'],
            'formUrl' => $request->fullUrl(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(
        SubmitCandidateEmploymentFormRequest $request,
        int $company,
        int $employee,
        string $token,
        HiringWorkflowService $hiringWorkflowService,
        EmployeeCodeGenerator $employeeCodeGenerator
    ): Response|RedirectResponse {
        $companyModel = Company::query()->findOrFail($company);
        $companyModel->makeCurrent();
        $employeeModel = $this->activeEmployee($company, $employee, $token);
        $candidate = $employeeModel->candidate;
        $experienceDetails = $this->experienceDetails($candidate);
        $hasPreviousEmployment = $experienceDetails['has_previous_employment'];

        $conditionalErrors = [];
        if ($hasPreviousEmployment) {
            $previousEmployments = $request->input('previous_employments', []);
            $previousEmployments = is_array($previousEmployments) ? $previousEmployments : [];
            $previousEmploymentsCount = $request->integer('previous_employments_count');

            if ($previousEmploymentsCount < 1 || $previousEmploymentsCount !== count($previousEmployments)) {
                $conditionalErrors['previous_employments_count'] = 'Enter the number of previous organizations and provide details for each one.';
            }

            foreach ($previousEmployments as $index => $previousEmployment) {
                foreach ([
                    'company_name',
                    'designation',
                    'start_date',
                    'end_date',
                    'last_ctc',
                    'notice_period_served',
                    'reason_for_leaving',
                ] as $field) {
                    if (blank($previousEmployment[$field] ?? null)) {
                        $conditionalErrors["previous_employments.{$index}.{$field}"] = 'This field is required for each previous organization.';
                    }
                }
            }

            if (! $request->hasFile('relieving_letter')) {
                $conditionalErrors['relieving_letter'] = 'Upload a relieving letter for previous employment.';
            }
        }

        if ($conditionalErrors !== []) {
            return redirect()
                ->to($request->fullUrl())
                ->withErrors($conditionalErrors)
                ->withInput(Arr::except($request->input(), [
                    'aadhaar_number',
                    'pan_number',
                    'uan',
                    'driving_license_number',
                    'passport_number',
                    'esic_number',
                    'account_number',
                    'ifsc_code',
                    'alternate_mobile',
                    'emergency_contact_number',
                ]));
        }

        $validated = $request->validated();
        $documentTypes = [
            'photo' => 'photo',
            'education_certificate' => 'education_certificate',
            'cancelled_cheque' => 'cancelled_cheque',
            'relieving_letter' => 'relieving_letter',
        ];
        if (! $hasPreviousEmployment) {
            $documentTypes = Arr::except($documentTypes, ['relieving_letter']);
        }
        $storedDocuments = [];

        try {
            foreach ($documentTypes as $field => $documentType) {
                $file = $request->file($field);
                if (! $file) {
                    continue;
                }

                $filename = Str::uuid().'.'.$file->guessExtension();
                $path = $file->storeAs(
                    "employee-documents/{$company}/{$employee}",
                    $filename,
                    'local'
                );
                if (! is_string($path) || $path === '') {
                    throw new RuntimeException("Unable to store the {$documentType} document.");
                }

                $storedDocuments[] = [
                    'document_type' => $documentType,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size' => (int) $file->getSize(),
                ];
            }

            DB::connection('tenant')->transaction(function () use (
                $company,
                $employee,
                $token,
                $validated,
                $storedDocuments,
                $hiringWorkflowService,
                $employeeCodeGenerator,
                $companyModel,
                $hasPreviousEmployment
            ): void {
                $employeeModel = $this->activeEmployee($company, $employee, $token, lockForUpdate: true);
                $candidate = Candidate::on('tenant')
                    ->where('company_id', $company)
                    ->findOrFail($employeeModel->candidate_id);

                $profile = array_diff_key($validated, array_flip([
                    'photo',
                    'education_certificate',
                    'cancelled_cheque',
                    'relieving_letter',
                ]));
                if (! $hasPreviousEmployment) {
                    $profile = Arr::except($profile, [
                        'previous_employments_count',
                        'previous_employments',
                        'previous_company_name',
                        'previous_designation',
                        'previous_employment_start_date',
                        'previous_employment_end_date',
                        'previous_last_ctc',
                        'reason_for_leaving',
                        'notice_period_served',
                    ]);
                } else {
                    $previousEmployments = array_values($validated['previous_employments'] ?? []);
                    $firstPreviousEmployment = $previousEmployments[0] ?? [];
                    $profile['previous_employments_count'] = count($previousEmployments);
                    $profile['previous_employments'] = $previousEmployments;
                    $profile['previous_company_name'] = $firstPreviousEmployment['company_name'] ?? null;
                    $profile['previous_designation'] = $firstPreviousEmployment['designation'] ?? null;
                    $profile['previous_employment_start_date'] = $firstPreviousEmployment['start_date'] ?? null;
                    $profile['previous_employment_end_date'] = $firstPreviousEmployment['end_date'] ?? null;
                    $profile['previous_last_ctc'] = $firstPreviousEmployment['last_ctc'] ?? null;
                    $profile['notice_period_served'] = $firstPreviousEmployment['notice_period_served'] ?? null;
                    $profile['reason_for_leaving'] = $firstPreviousEmployment['reason_for_leaving'] ?? null;
                }

                if (
                    (
                        blank($employeeModel->employee_code)
                        || preg_match('/\AEMP-\d{4}-\d+\z/', (string) $employeeModel->employee_code) === 1
                    )
                    && EmployeeCodeSetting::on('tenant')
                        ->where('company_id', $company)
                        ->where('is_active', true)
                        ->exists()
                ) {
                    $employeeCodeGenerator->assign($employeeModel, $companyModel);
                }

                $employeeModel->update([
                    'personal_email' => $candidate->email,
                    'employment_profile' => $profile,
                    'status' => 'in_progress',
                    'employment_form_token_hash' => null,
                    'employment_form_token_expires_at' => null,
                    'employment_form_submitted_at' => now(),
                ]);

                foreach ($storedDocuments as $document) {
                    EmployeeDocument::on('tenant')->create([
                        'company_id' => $company,
                        'employee_id' => $employeeModel->id,
                        ...$document,
                    ]);
                }

                $hiringWorkflowService->queueCandidateEmploymentFormSubmittedNotification(
                    $companyModel,
                    $candidate->application()->firstOrFail(),
                    $candidate
                );
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete(array_column($storedDocuments, 'path'));

            throw $exception;
        }

        return response()->view('candidate-employment-form-submitted', [
            'company' => $companyModel,
            'candidateName' => $employeeModel->name,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function activeEmployee(
        int $companyId,
        int $employeeId,
        string $token,
        bool $lockForUpdate = false
    ): Employee {
        $query = Employee::on('tenant')
            ->where('company_id', $companyId)
            ->whereKey($employeeId)
            ->where('employment_form_token_hash', hash('sha256', $token))
            ->where('employment_form_token_expires_at', '>', now())
            ->whereNull('employment_form_submitted_at');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $employee = $query->first();
        if (! $employee) {
            throw new HttpResponseException(
                response()->view('candidate-employment-form-expired', status: 410)
                    ->header('Cache-Control', 'no-store, private')
            );
        }

        return $employee;
    }

    /**
     * @return array{has_previous_employment: bool, label: string}
     */
    private function experienceDetails(Candidate $candidate): array
    {
        $applicationExperience = $candidate->application?->total_experience_years;
        if ($applicationExperience !== null) {
            $experienceYears = (int) floor((float) $applicationExperience);
            $experienceMonths = (int) ((float) $applicationExperience * 12) % 12;
        } else {
            $experienceYears = (int) floor((float) $candidate->experience_years);
            $experienceMonths = (int) $candidate->experience_months;
        }

        return [
            'has_previous_employment' => $experienceYears > 0 || $experienceMonths > 0,
            'label' => "{$experienceYears} years, {$experienceMonths} months",
        ];
    }
}
