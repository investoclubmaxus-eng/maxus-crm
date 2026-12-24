<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\StoreCandidateRequest;
use App\Http\Requests\CompanyRealEstate\UpdateCandidateRequest;
use App\Mail\CompanyRealEstate\EmployeeApprovalOtpMail;
use App\Models\BgvCase;
use App\Models\Candidate;
use App\Models\CandidateJoiningDateHistory;
use App\Models\CandidateLoiDocument;
use App\Models\CandidateLoiSubmission;
use App\Models\CandidateOfferLetter;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Grade;
use App\Models\User;
use App\Services\CompanyRealEstate\EmployeeLoginEmailService;
use App\Services\CompanyRealEstate\HiringWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CandidateController extends Controller
{
    private function resolveCompany(Request $request): Company
    {
        $user = $request->user();
        abort_unless($user, 401, 'Unauthenticated.');

        $companyId = $request->header('X-Company-Id')
            ?? $request->input('company_id')
            ?? $request->query('company_id');

        if ($user->user_type === 'Super Admin') {
            $company = Company::query()
                ->where('status', 'active')
                ->when($companyId, fn ($query) => $query->whereKey($companyId))
                ->first();

            abort_if(! $company, 404, 'Selected company not found or inactive.');
            $company->makeCurrent();

            return $company;
        }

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
        $company->makeCurrent();

        return $company;
    }

    private function authorizedBranchIds(Request $request, Company $company): ?array
    {
        $user = $request->user();

        if ($user->user_type !== 'Sub Admin') {
            return null;
        }

        return DB::connection('tenant')->table('branch_user_access')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->pluck('branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function ensureCandidateTable(): void
    {
        abort_unless(
            Schema::connection('tenant')->hasTable('candidates'),
            503,
            'Candidate database setup is missing. Apply the tenant migrations and try again.'
        );
    }

    private function ensureEmployeeTable(): void
    {
        abort_unless(
            Schema::connection('tenant')->hasTable('employees'),
            503,
            'Employee database setup is missing. Apply the tenant migrations and try again.'
        );
    }

    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $this->ensureCandidateTable();
        $branchIds = $this->authorizedBranchIds($request, $company);

        $offersQuery = CandidateOfferLetter::on('tenant')
            ->with(['application.department', 'application.designation'])
            ->where('company_id', $company->id)
            ->whereNotNull('sent_at');

        if ($branchIds !== null) {
            $offersQuery->whereIn('branch_id', $branchIds);
        }

        $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'designation_id' => ['nullable', 'integer'],
            'offer_status' => ['nullable', 'string', 'in:accepted,declined,awaiting_response,acceptance_expired'],
            'candidate_status' => ['nullable', 'string'],
            'joining_date' => ['nullable', 'date'],
        ]);

        if ($request->filled('branch_id')) {
            $branchId = (int) $request->integer('branch_id');
            if ($branchIds !== null && ! in_array($branchId, $branchIds, true)) {
                abort(403, 'You do not have access to the selected branch.');
            }
            $offersQuery->where('branch_id', $branchId);
        }

        if ($request->filled('department_id')) {
            $offersQuery->whereHas('application', fn ($query) => $query->where('department_id', $request->integer('department_id')));
        }
        if ($request->filled('designation_id')) {
            $offersQuery->whereHas('application', fn ($query) => $query->where('designation_id', $request->integer('designation_id')));
        }
        if ($request->filled('offer_status')) {
            $offersQuery->where('status', $request->string('offer_status')->toString());
        }
        if ($request->filled('joining_date')) {
            $offersQuery->whereDate('joining_date', $request->date('joining_date'));
        }

        if ($request->filled('candidate_status')) {
            $candidateStatus = $request->string('candidate_status')->toString();
            if (in_array($candidateStatus, ['no_action', 'offer_rejected', 'expired'], true)) {
                $offerStatus = match ($candidateStatus) {
                    'no_action' => 'awaiting_response',
                    'offer_rejected' => 'declined',
                    'expired' => 'acceptance_expired',
                };
                $offersQuery->where('status', $offerStatus);
            } elseif ($candidateStatus === 'accepted') {
                $offersQuery->where('status', 'accepted');
            } else {
                $offersQuery->whereIn('id', Candidate::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('candidate_status', $candidateStatus)
                    ->pluck('offer_letter_id'));
            }
        }

        $perPage = min((int) $request->integer('per_page', 15), 100);
        $statsQuery = clone $offersQuery;
        $stats = [
            'total' => (clone $statsQuery)->count(),
            'accepted' => (clone $statsQuery)->where('status', 'accepted')->count(),
            'rejected' => (clone $statsQuery)->where('status', 'declined')->count(),
            'no_action' => (clone $statsQuery)->where('status', 'awaiting_response')->count(),
            'expired' => (clone $statsQuery)->where('status', 'acceptance_expired')->count(),
        ];
        $offers = $offersQuery->orderByDesc('sent_at')->orderByDesc('id')->paginate($perPage);

        $offerIds = collect($offers->items())->pluck('id')->all();
        $candidates = Candidate::on('tenant')
            ->whereIn('offer_letter_id', $offerIds)
            ->get()
            ->keyBy('offer_letter_id');
        $branches = DB::connection('tenant')->table('branches')
            ->where('company_id', $company->id)
            ->whereIn('id', collect($offers->items())->pluck('branch_id')->filter()->unique()->all())
            ->get(['id', 'name', 'address', 'city', 'state', 'country'])
            ->keyBy('id');

        $data = collect($offers->items())->map(function (CandidateOfferLetter $offer) use ($candidates, $branches): array {
            $application = $offer->application;
            $candidate = $candidates->get($offer->id);
            $branch = $offer->branch_id ? $branches->get((int) $offer->branch_id) : null;
            $branchLocation = collect([
                $branch?->address,
                $branch?->city,
                $branch?->state,
                $branch?->country,
            ])
                ->filter()
                ->unique()
                ->implode(', ');
            $offerStatus = match ($offer->status) {
                'accepted' => 'accepted',
                'declined' => 'rejected',
                'acceptance_expired' => 'acceptance_expired',
                default => 'awaiting_response',
            };
            $candidateStatus = $candidate?->candidate_status ?? match ($offer->status) {
                'accepted' => 'accepted',
                'declined' => 'offer_rejected',
                'acceptance_expired' => 'expired',
                default => 'no_action',
            };

            return [
                'serial_number' => null,
                'candidate_id' => $candidate?->id,
                'candidate_code' => $candidate?->candidate_code,
                'candidate_name' => $application?->full_name ?? data_get($offer->placeholder_values, 'candidate_name'),
                'email' => $candidate?->email ?? $offer->recipient_email,
                'mobile_number' => $candidate?->phone ?? $application?->phone,
                'company_id' => $offer->company_id,
                'branch_id' => $offer->branch_id,
                'branch_name' => $branch?->name,
                'branch_location' => $branchLocation ?: null,
                'department_id' => $application?->department_id,
                'department' => $application?->department?->name,
                'designation_id' => $application?->designation_id,
                'designation' => $application?->designation?->name,
                'grade' => $candidate?->grade?->name,
                'experience_years' => $application?->total_experience_years,
                'proposed_salary' => $offer->annual_ctc ?? $offer->stipend_amount,
                'joining_date' => $offer->joining_date?->toDateString(),
                'offer_letter_sent_date' => $offer->sent_at?->toIso8601String(),
                'offer_response_status' => $offerStatus,
                'candidate_status' => $candidateStatus,
                'offer_letter_id' => $offer->id,
                'offer_letter_reference' => $offer->reference,
                'offer_letter_status' => $offer->status,
                'offer_response_remarks' => $offer->response_remarks,
                'responded_at' => $offer->responded_at?->toIso8601String(),
                'can_create_candidate' => $offer->status === 'accepted'
                    && $candidate === null
                    && $this->bgvApprovedForOffer($offer),
                'has_candidate' => $candidate !== null,
            ];
        });

        $data = $data->values()->map(function (array $row, int $index) use ($offers): array {
            $row['serial_number'] = (($offers->currentPage() - 1) * $offers->perPage()) + $index + 1;

            return $row;
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'stats' => $stats,
            'pagination' => [
                'current_page' => $offers->currentPage(),
                'last_page' => $offers->lastPage(),
                'per_page' => $offers->perPage(),
                'total' => $offers->total(),
            ],
            'filters' => [
                'companies' => [$company->only(['id', 'name', 'code'])],
                'branches' => DB::connection('tenant')->table('branches')
                    ->where('company_id', $company->id)
                    ->when($branchIds !== null, fn ($query) => $query->whereIn('id', $branchIds))
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get(['id', 'name', 'code']),
            ],
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $this->ensureCandidateTable();
        $this->ensureEmployeeTable();
        $branchIds = $this->authorizedBranchIds($request, $company);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $employeesQuery = Employee::on('tenant')
            ->with(['candidate.application.department', 'candidate.application.designation'])
            ->where('company_id', $company->id);

        if ($branchIds !== null) {
            $employeesQuery->whereHas('candidate', fn (Builder $query) => $query->whereIn('branch_id', $branchIds));
        }

        $search = trim($validated['search'] ?? '');
        if ($search !== '') {
            $employeesQuery->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('candidate', fn (Builder $candidateQuery) => $candidateQuery
                        ->where('phone', 'like', "%{$search}%"));
            });
        }

        $perPage = min((int) ($validated['per_page'] ?? 15), 100);
        $employees = $employeesQuery
            ->orderByDesc('id')
            ->paginate($perPage);

        $data = collect($employees->items())
            ->values()
            ->map(function (Employee $employee, int $index) use ($employees): array {
                $candidate = $employee->candidate;

                return [
                    'serial_number' => (($employees->currentPage() - 1) * $employees->perPage()) + $index + 1,
                    'employee_id' => $employee->id,
                    'candidate_id' => $candidate?->id,
                    'name' => $employee->name,
                    'email' => $employee->email,
                    'phone' => $candidate?->phone,
                    'department' => $candidate?->application?->department?->name,
                    'designation' => $candidate?->application?->designation?->name,
                    'joining_date' => $candidate?->joining_date?->toDateString(),
                    'candidate_status' => $candidate?->candidate_status,
                    'account_status' => $employee->status,
                    'employee_code' => $employee->employee_code,
                    'employee_status' => $employee->status,
                    'login_status' => $candidate?->account_status ?? $employee->status,
                    'probation_period' => '6 Months',
                    'approval_status' => $employee->approval_status ?? 'pending',
                    'approved_at' => $employee->approved_at?->toIso8601String(),
                    'employment_form_submitted_at' => $employee->employment_form_submitted_at?->toIso8601String(),
                    'experience_years' => $candidate?->experience_years !== null
                        ? (float) $candidate->experience_years
                        : null,
                    'experience_months' => $candidate?->experience_months !== null
                        ? (int) $candidate->experience_months
                        : null,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $data,
            'pagination' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
            ],
        ]);
    }

    public function employeeDetails(Request $request, int $employeeId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $this->ensureCandidateTable();
        $this->ensureEmployeeTable();
        abort_unless(
            Schema::connection('tenant')->hasTable('employee_documents'),
            503,
            'Employee document setup is missing. Apply the tenant migrations and try again.'
        );

        $branchIds = $this->authorizedBranchIds($request, $company);
        $employeeQuery = Employee::on('tenant')
            ->with([
                'candidate.application.department',
                'candidate.application.designation',
                'candidate.grade',
                'documents' => fn ($query) => $query->orderBy('document_type'),
            ])
            ->where('company_id', $company->id)
            ->whereKey($employeeId);

        if ($branchIds !== null) {
            $employeeQuery->whereHas('candidate', fn (Builder $query) => $query->whereIn('branch_id', $branchIds));
        }

        $employee = $employeeQuery->firstOrFail();
        $candidate = $employee->candidate;
        $profile = $employee->employment_profile ?? [];
        $loiDocuments = collect($candidate?->loiSubmission?->documents)
            ->filter(fn (CandidateLoiDocument $document): bool => in_array(
                $document->document_type,
                [
                    'identity_verification',
                    'pan_card',
                    'bank_statement_combined',
                    'previous_employer_offer_letter',
                    'additional_document',
                ],
                true
            ))
            ->values();

        $applicationDocuments = collect();
        if (
            $candidate?->application
            && Schema::connection('tenant')->hasTable('job_application_documents')
        ) {
            $applicationDocuments = collect($candidate->application->documents)
                ->filter(fn ($document): bool => in_array(
                    $document->document_type,
                    ['resume', 'additional'],
                    true
                ))
                ->map(fn ($document): array => [
                    'source' => 'application',
                    'id' => $document->id,
                    'document_type' => $document->document_type,
                    'document_name' => $document->document_type === 'resume'
                        ? 'CV / Resume'
                        : ($document->original_name ?: 'Additional Document'),
                    'original_name' => $document->original_name,
                    'mime_type' => $document->mime_type,
                    'size' => $document->file_size,
                    'application_id' => $candidate->application->id,
                ])
                ->values();
        }

        if (
            $candidate?->application
            && filled($candidate->application->resume_path)
            && ! $applicationDocuments->contains(
                fn (array $document): bool => $document['document_type'] === 'resume'
            )
        ) {
            $applicationDocuments->push([
                'source' => 'application',
                'id' => null,
                'document_type' => 'resume',
                'document_name' => 'CV / Resume',
                'original_name' => $candidate->application->resume_document_name ?: 'CV / Resume',
                'mime_type' => 'application/pdf',
                'size' => null,
                'application_id' => $candidate->application->id,
            ]);
        }
        $manager = $candidate?->reporting_manager_id
            ? User::on('landlord')
                ->whereKey($candidate->reporting_manager_id)
                ->whereNull('deleted_at')
                ->first(['id', 'name', 'email', 'phone', 'user_type'])
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'employee' => [
                    'id' => $employee->id,
                    'employee_code' => $employee->employee_code,
                    'name' => $employee->name,
                    'login_email' => $employee->email,
                    'personal_email' => $employee->personal_email,
                    'phone' => $employee->phone,
                    'status' => $employee->status,
                    'approval_status' => $employee->approval_status ?? 'pending',
                    'approved_at' => $employee->approved_at?->toIso8601String(),
                    'last_login_at' => $employee->last_login_at?->toIso8601String(),
                    'employment_form_submitted_at' => $employee->employment_form_submitted_at?->toIso8601String(),
                ],
                'personal_details' => Arr::only($profile, [
                    'father_mother_name',
                    'date_of_birth',
                    'gender',
                    'marital_status',
                    'nationality',
                    'blood_group',
                    'alternate_mobile',
                    'highest_education',
                    'current_address_line',
                    'current_city',
                    'current_pincode',
                    'permanent_address_line',
                    'permanent_city',
                    'permanent_pincode',
                ]),
                'employment_details' => [
                    'experience_years' => $candidate?->experience_years,
                    'experience_months' => $candidate?->experience_months,
                    'department' => $candidate?->application?->department?->name,
                    'designation' => $candidate?->application?->designation?->name,
                    'grade' => $candidate?->grade?->grade_name,
                    'employment_type' => $candidate?->employment_type,
                    'proposed_salary' => $candidate?->proposed_salary,
                    'currency' => $candidate?->currency,
                    'joining_date' => $candidate?->joining_date?->toDateString(),
                    'reporting_manager' => $manager ? [
                        'name' => $manager->name,
                        'email' => $manager->email,
                        'phone' => $manager->phone,
                        'role' => $manager->user_type,
                    ] : null,
                ],
                'bank_work_details' => Arr::only($profile, [
                    'uan',
                    'esic_number',
                    'passport_number',
                    'bank_name',
                    'bank_branch',
                    'account_number',
                    'ifsc_code',
                ]),
                'previous_employments' => ! empty($profile['previous_employments'])
                    ? array_values($profile['previous_employments'])
                    : (($profile['previous_company_name'] ?? null) || ($profile['previous_designation'] ?? null)
                        ? [[
                            'company_name' => $profile['previous_company_name'] ?? null,
                            'designation' => $profile['previous_designation'] ?? null,
                            'start_date' => $profile['previous_employment_start_date'] ?? null,
                            'end_date' => $profile['previous_employment_end_date'] ?? null,
                            'last_ctc' => $profile['previous_last_ctc'] ?? null,
                            'notice_period_served' => $profile['notice_period_served'] ?? null,
                            'reason_for_leaving' => $profile['reason_for_leaving'] ?? null,
                        ]]
                        : []),
                'emergency_contact_details' => Arr::only($profile, [
                    'emergency_contact_name',
                    'emergency_contact_number',
                    'emergency_contact_relationship',
                    'emergency_contact_address',
                    'emergency_contact_city',
                    'emergency_contact_pincode',
                ]),
                'documents' => $employee->documents->map(function (EmployeeDocument $document): array {
                    $documentName = Str::title(str_replace('_', ' ', $document->document_type));
                    if ($document->document_type === 'photo') {
                        $documentName = 'Passport-size Photo';
                    } elseif ($document->document_type === 'education_certificate') {
                        $documentName = 'Highest Education Certificate';
                    } elseif ($document->document_type === 'cancelled_cheque') {
                        $documentName = 'Cancelled Cheque';
                    } elseif ($document->document_type === 'relieving_letter') {
                        $documentName = 'Relieving Letter';
                    } elseif (str_starts_with($document->document_type, 'additional_document')) {
                        $documentName = 'Additional Document';
                    }

                    return [
                        'source' => 'employee',
                        'id' => $document->id,
                        'document_type' => $document->document_type,
                        'document_name' => $documentName,
                        'original_name' => $document->original_name,
                        'mime_type' => $document->mime_type,
                        'size' => $document->size,
                        'uploaded_at' => $document->created_at?->toIso8601String(),
                    ];
                })->values(),
                'loi_documents' => $loiDocuments->map(function (CandidateLoiDocument $document) use ($candidate): array {
                    $documentName = Str::title(str_replace('_', ' ', $document->document_type));
                    if ($document->document_type === 'identity_verification') {
                        $documentName = 'Aadhaar Document';
                    } elseif ($document->document_type === 'pan_card') {
                        $documentName = 'PAN Document';
                    } elseif ($document->document_type === 'bank_statement_combined') {
                        $documentName = 'Bank Statement';
                    } elseif ($document->document_type === 'previous_employer_offer_letter') {
                        $documentName = 'Previous Employer Offer Letter';
                    } elseif ($document->document_type === 'additional_document') {
                        $documentName = 'Additional Document';
                    }

                    return [
                        'source' => 'loi',
                        'id' => $document->id,
                        'document_type' => $document->document_type,
                        'document_name' => $documentName,
                        'original_name' => basename($document->file_path ?: ''),
                        'mime_type' => $document->mime_type,
                        'size' => $document->file_size,
                        'uploaded_at' => $document->created_at?->toIso8601String(),
                        'application_id' => $candidate?->application?->id,
                        'loi_submission_id' => $candidate?->loi_submission_id,
                    ];
                })->values(),
                'application_documents' => $applicationDocuments,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function sendEmployeeApprovalOtp(Request $request, int $employeeId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $employee = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($employeeId)
            ->firstOrFail();

        abort_unless(
            filled($employee->employment_form_submitted_at),
            422,
            'Employee approval is available only after the employee submits the employment details form.'
        );

        $recipient = trim((string) $employee->email);
        abort_unless(filled($recipient), 422, 'The employee does not have an official email address.');

        $otp = (string) random_int(100000, 999999);
        $cacheKey = "employee-approval-otp:{$company->id}:{$employee->id}";
        Cache::put($cacheKey, Hash::make($otp), now()->addMinutes(10));

        Mail::to($recipient)->send(
            new EmployeeApprovalOtpMail(
                $employee->name,
                $otp,
                $company->name
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Approval OTP sent to the employee official email.',
            'data' => [
                'email' => $recipient,
                'expires_in_seconds' => 600,
            ],
        ]);
    }

    public function verifyEmployeeApprovalOtp(Request $request, int $employeeId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validate([
            'otp' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $employee = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($employeeId)
            ->firstOrFail();

        $cacheKey = "employee-approval-otp:{$company->id}:{$employee->id}";
        $hashedOtp = Cache::get($cacheKey);
        abort_unless(
            is_string($hashedOtp) && Hash::check($validated['otp'], $hashedOtp),
            422,
            'The OTP is invalid or has expired.'
        );
        abort_unless(
            filled($employee->employment_form_submitted_at),
            422,
            'Employee approval is available only after the employee submits the employment details form.'
        );

        DB::connection('tenant')->transaction(function () use ($employee, $request): void {
            $employee->update([
                'approval_status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $request->user()?->id,
                'status' => 'active',
            ]);
        });

        Cache::forget($cacheKey);

        return response()->json([
            'success' => true,
            'message' => 'Employee approved successfully.',
            'data' => [
                'approval_status' => 'approved',
                'employee_status' => 'active',
            ],
        ]);
    }

    public function updateEmployeeStatus(Request $request, int $employeeId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,in_progress,active,inactive'],
        ]);

        $employee = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($employeeId)
            ->firstOrFail();

        if (
            $validated['status'] === 'active'
            && blank($employee->employment_form_submitted_at)
        ) {
            throw ValidationException::withMessages([
                'status' => ['Employee status cannot be Active until the employee submits the employment details form.'],
            ]);
        }

        $employee->update(['status' => $validated['status']]);

        return response()->json([
            'success' => true,
            'message' => 'Employee status updated successfully.',
            'data' => [
                'status' => $employee->status,
            ],
        ]);
    }

    public function updateEmployeeDetails(Request $request, int $employeeId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'personal_email' => ['nullable', 'email', 'max:255'],
            'official_email' => ['nullable', 'email', 'max:255'],
            'status' => ['nullable', 'string', 'in:pending,in_progress,active,inactive'],
            'personal_details' => ['sometimes', 'array'],
            'employment_details' => ['sometimes', 'array'],
            'bank_work_details' => ['sometimes', 'array'],
            'emergency_contact_details' => ['sometimes', 'array'],
            'previous_employments' => ['sometimes', 'array'],
        ]);

        $employee = Employee::on('tenant')
            ->with(['candidate.application'])
            ->where('company_id', $company->id)
            ->whereKey($employeeId)
            ->firstOrFail();

        if (
            ($validated['status'] ?? null) === 'active'
            && blank($employee->employment_form_submitted_at)
        ) {
            throw ValidationException::withMessages([
                'status' => ['Employee status cannot be Active until the employee submits the employment details form.'],
            ]);
        }

        DB::connection('tenant')->transaction(function () use ($employee, $validated): void {
            $profile = $employee->employment_profile ?? [];
            if (array_key_exists('personal_details', $validated)) {
                $profile = array_merge($profile, $validated['personal_details']);
            }
            if (array_key_exists('bank_work_details', $validated)) {
                $profile = array_merge($profile, $validated['bank_work_details']);
            }
            if (array_key_exists('emergency_contact_details', $validated)) {
                $profile = array_merge($profile, $validated['emergency_contact_details']);
            }
            if (array_key_exists('previous_employments', $validated)) {
                $profile['previous_employments'] = array_values($validated['previous_employments']);
                $profile['previous_employments_count'] = count($validated['previous_employments']);
                $firstPreviousEmployment = $validated['previous_employments'][0] ?? [];
                $profile['previous_company_name'] = $firstPreviousEmployment['company_name'] ?? null;
                $profile['previous_designation'] = $firstPreviousEmployment['designation'] ?? null;
                $profile['previous_employment_start_date'] = $firstPreviousEmployment['start_date'] ?? null;
                $profile['previous_employment_end_date'] = $firstPreviousEmployment['end_date'] ?? null;
                $profile['previous_last_ctc'] = $firstPreviousEmployment['last_ctc'] ?? null;
                $profile['notice_period_served'] = $firstPreviousEmployment['notice_period_served'] ?? null;
                $profile['reason_for_leaving'] = $firstPreviousEmployment['reason_for_leaving'] ?? null;
            }

            $employeeUpdates = [
                'name' => $validated['name'],
                'phone' => $validated['phone'] ?? null,
                'personal_email' => $validated['personal_email'] ?? null,
                'employment_profile' => $profile,
            ];
            if (array_key_exists('official_email', $validated) && filled($validated['official_email'])) {
                $employeeUpdates['email'] = strtolower(trim($validated['official_email']));
            }
            if (array_key_exists('status', $validated)) {
                $employeeUpdates['status'] = $validated['status'];
            }
            $employee->update($employeeUpdates);

            $candidate = $employee->candidate;
            if ($candidate && array_key_exists('employment_details', $validated)) {
                $employment = $validated['employment_details'];
                $candidateUpdates = [];
                if (array_key_exists('joining_date', $employment)) {
                    $candidateUpdates['joining_date'] = $employment['joining_date'] ?: null;
                }
                if (array_key_exists('employment_type', $employment)) {
                    $candidateUpdates['employment_type'] = $employment['employment_type'] ?: null;
                }
                if (array_key_exists('proposed_salary', $employment)) {
                    $candidateUpdates['proposed_salary'] = $employment['proposed_salary'] ?: null;
                }
                if (array_key_exists('experience_years', $employment)) {
                    $candidateUpdates['experience_years'] = $employment['experience_years'];
                }
                if (array_key_exists('experience_months', $employment)) {
                    $candidateUpdates['experience_months'] = $employment['experience_months'];
                }
                if ($candidateUpdates !== []) {
                    $candidate->update($candidateUpdates);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Employee details updated successfully.',
        ]);
    }

    public function uploadEmployeeAdditionalDocument(Request $request, int $employeeId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validate([
            'documents' => ['required', 'array', 'min:1', 'max:10'],
            'documents.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
            'document_name' => ['nullable', 'string', 'max:120'],
        ]);

        $employee = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($employeeId)
            ->firstOrFail();

        $uploaded = [];
        foreach ($request->file('documents') as $file) {
            $filename = Str::uuid().'.'.$file->guessExtension();
            $path = $file->storeAs(
                "employee-documents/{$company->id}/{$employee->id}",
                $filename,
                'local'
            );
            abort_unless(is_string($path) && $path !== '', 500, 'Unable to store the additional document.');

            $document = EmployeeDocument::on('tenant')->create([
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'document_type' => 'additional_document_'.Str::lower(Str::random(12)),
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => (int) $file->getSize(),
            ]);
            $uploaded[] = $document->id;
        }

        return response()->json([
            'success' => true,
            'message' => 'Additional document uploaded successfully.',
            'data' => ['document_ids' => $uploaded],
        ], 201);
    }

    public function deleteEmployeeDocument(Request $request, int $employeeId, int $documentId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $employee = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($employeeId)
            ->firstOrFail();

        $document = EmployeeDocument::on('tenant')
            ->where('company_id', $company->id)
            ->where('employee_id', $employee->id)
            ->whereKey($documentId)
            ->firstOrFail();

        Storage::disk('local')->delete($document->path);
        $document->delete();

        return response()->json([
            'success' => true,
            'message' => 'Document removed successfully.',
        ]);
    }

    public function employeeDocument(
        Request $request,
        int $employeeId,
        int $documentId,
        string $action
    ): Response {
        abort_unless(in_array($action, ['view', 'download'], true), 404);

        $company = $this->resolveCompany($request);
        $this->ensureCandidateTable();
        $this->ensureEmployeeTable();
        abort_unless(
            Schema::connection('tenant')->hasTable('employee_documents'),
            503,
            'Employee document setup is missing. Apply the tenant migrations and try again.'
        );

        $branchIds = $this->authorizedBranchIds($request, $company);
        $employeeQuery = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($employeeId);

        if ($branchIds !== null) {
            $employeeQuery->whereHas('candidate', fn (Builder $query) => $query->whereIn('branch_id', $branchIds));
        }

        $employee = $employeeQuery->firstOrFail();
        $document = EmployeeDocument::on('tenant')
            ->where('company_id', $company->id)
            ->where('employee_id', $employee->id)
            ->findOrFail($documentId);

        abort_unless(Storage::disk('local')->exists($document->path), 404, 'Employee document not found.');

        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($document->original_name)) ?: 'employee-document';
        $path = Storage::disk('local')->path($document->path);
        $headers = [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($action === 'view') {
            abort_unless(
                in_array($document->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true),
                415,
                'Preview is not available for this file type.'
            );

            $headers['Content-Disposition'] = 'inline; filename="'.$filename.'"';
            $response = response()->file($path, $headers);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        }

        $response = response()->download($path, $filename, $headers);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function bgvApprovedForOffer(CandidateOfferLetter $offer): bool
    {
        $loi = CandidateLoiSubmission::on('tenant')
            ->where('application_id', $offer->application_id)
            ->where('hiring_approval_id', $offer->hiring_approval_id)
            ->latest('id')
            ->first();

        if (! $loi) {
            return false;
        }

        return BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $loi->id)
            ->where('status', 'approved')
            ->exists();
    }

    public function createContext(
        Request $request,
        EmployeeLoginEmailService $employeeLoginEmailService,
        int $offerLetterId
    ): JsonResponse {
        $company = $this->resolveCompany($request);
        $this->ensureCandidateTable();

        $offer = CandidateOfferLetter::on('tenant')
            ->with(['application.department', 'application.designation'])
            ->where('company_id', $company->id)
            ->findOrFail($offerLetterId);

        abort_unless($offer->status === 'accepted', 422, 'Candidate creation is available only after the offer is accepted.');
        abort_if(Candidate::on('tenant')->where('offer_letter_id', $offer->id)->exists(), 409, 'A Candidate has already been created for this offer.');

        $application = $offer->application;
        $candidateEmail = strtolower(trim((string) $offer->recipient_email));
        $loi = CandidateLoiSubmission::on('tenant')
            ->where('application_id', $offer->application_id)
            ->where('hiring_approval_id', $offer->hiring_approval_id)
            ->latest('id')
            ->first();

        abort_unless($loi, 422, 'The linked LOI submission was not found.');
        $bgv = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $loi->id)
            ->where('status', 'approved')
            ->latest('id')
            ->first();
        abort_unless($bgv, 422, 'Candidate creation requires an approved BGV case.');

        $branchIds = $this->authorizedBranchIds($request, $company);
        $branchId = $offer->branch_id ? (int) $offer->branch_id : (int) $application->branch_id;
        if ($branchId && $branchIds !== null && ! in_array($branchId, $branchIds, true)) {
            abort(403, 'You do not have access to this candidate branch.');
        }

        $branch = $branchId
            ? DB::connection('tenant')->table('branches')
                ->where('company_id', $company->id)
                ->where('id', $branchId)
                ->first(['name', 'address', 'city', 'state', 'country'])
            : null;
        $branchLocation = collect([
            $branch?->address,
            $branch?->city,
            $branch?->state,
            $branch?->country,
        ])
            ->filter()
            ->unique()
            ->implode(', ');

        $aadhaarName = $loi->identity_verified_name ?: $loi->aadhaar_name;
        $verifiedName = filled($aadhaarName) ? $aadhaarName : $application->full_name;
        $timezone = (string) config('app.timezone', 'Asia/Kolkata');
        $today = Carbon::now($timezone)->toDateString();
        $latestJoiningDate = Carbon::now($timezone)->addDays(10)->toDateString();

        $gradeId = DB::connection('tenant')->table('grade_designations')
            ->where('designation_id', $application->designation_id)
            ->orderByDesc('id')
            ->value('grade_id');

        $grades = $gradeId
            ? Grade::on('tenant')
                ->where('company_id', $company->id)
                ->where('department_id', $application->department_id)
                ->where('status', 'active')
                ->whereKey((int) $gradeId)
                ->get(['id', 'grade_code', 'grade_name'])
            : collect();

        $gradeId = $grades->first()?->id;
        $experienceYears = (float) $application->total_experience_years;
        $employmentType = $experienceYears >= 1
            ? 'Full-time'
            : ($experienceYears > 0 ? 'Trainee' : 'Intern');

        return response()->json([
            'success' => true,
            'data' => [
                'candidate_code' => null,
                'candidate_name' => $verifiedName,
                'suggested_login_email' => $employeeLoginEmailService
                    ->suggestForName($verifiedName, $company),
                'aadhaar_name' => $loi->aadhaar_name ?: $verifiedName,
                'aadhaar_last_four' => $loi->aadhaar_last_four,
                'pan_name' => $loi->pan_name,
                'pan_number' => $loi->pan_number,
                'pan_last_four' => $loi->pan_number ? substr($loi->pan_number, -4) : null,
                'email' => $candidateEmail,
                'phone' => $application->phone,
                'address' => $application->current_location,
                'experience_years' => (int) floor((float) $application->total_experience_years),
                'experience_months' => (int) ((float) $application->total_experience_years * 12) % 12,
                'company' => $company->only(['id', 'name', 'code']),
                'branch_id' => $offer->branch_id,
                'branch_location' => $branchLocation ?: null,
                'department_id' => $application->department_id,
                'department' => $application->department?->name,
                'designation_id' => $application->designation_id,
                'designation' => $application->designation?->name,
                'employment_type' => $employmentType,
                'proposed_salary' => $offer->annual_ctc ?? $offer->stipend_amount,
                'currency' => $offer->placeholder_values['currency'] ?? 'INR',
                'joining_date' => $offer->joining_date?->toDateString() ?: $today,
                'joining_date_min' => $today,
                'joining_date_max' => $latestJoiningDate,
                'bgv_status' => $bgv->status,
                'offer_status' => $offer->status,
                'offer_letter' => [
                    'id' => $offer->id,
                    'reference' => $offer->reference,
                    'has_pdf' => filled($offer->pdf_path)
                        && Storage::disk('local')->exists($offer->pdf_path),
                ],
                'grade_id' => $gradeId,
                'grades' => $grades,
                'reporting_managers' => $this->reportingManagers(
                    $company,
                    $branchId ?: null,
                    $branchIds
                ),
                'login_conflict' => null,
            ],
        ]);
    }

    private function reportingManagers(Company $company, ?int $branchId, ?array $branchIds): array
    {
        $query = User::on('landlord')
            ->select('users.id', 'users.name', 'users.email', 'users.phone', 'users.user_type')
            ->join('company_user_access', 'company_user_access.user_id', '=', 'users.id')
            ->where('company_user_access.company_id', $company->id)
            ->where('company_user_access.status', 'active')
            ->where('users.status', 'active')
            ->whereNull('users.deleted_at');

        if ($branchId !== null) {
            $branchUserIds = DB::connection('tenant')->table('branch_user_access')
                ->where('company_id', $company->id)
                ->where('branch_id', $branchId)
                ->where('status', 'active')
                ->pluck('user_id');

            if (Schema::connection('tenant')->hasColumn('branches', 'user_id')) {
                $branchUserIds = $branchUserIds->merge(
                    DB::connection('tenant')->table('branches')
                        ->where('company_id', $company->id)
                        ->where('id', $branchId)
                        ->whereNotNull('user_id')
                        ->pluck('user_id')
                );
            }

            $query->whereIn('users.id', $branchUserIds);
        } elseif ($branchIds !== null) {
            $query->whereIn('users.id', DB::connection('tenant')->table('branch_user_access')
                ->where('company_id', $company->id)
                ->whereIn('branch_id', $branchIds)
                ->where('status', 'active')
                ->pluck('user_id'));
        }

        return $query->distinct()
            ->orderBy('users.name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->user_type,
                'department' => null,
                'employee_code' => null,
                'grade' => null,
            ])
            ->all();
    }

    public function store(
        StoreCandidateRequest $request,
        HiringWorkflowService $hiringWorkflowService,
        EmployeeLoginEmailService $employeeLoginEmailService
    ): JsonResponse {
        $company = $this->resolveCompany($request);
        $this->ensureCandidateTable();
        $this->ensureEmployeeTable();

        $validated = $request->validated();
        $email = strtolower(trim((string) $validated['email']));

        $timezone = (string) config('app.timezone', 'Asia/Kolkata');
        $today = Carbon::now($timezone)->startOfDay();
        $joiningDate = Carbon::parse($validated['joining_date'], $timezone)->startOfDay();
        if ($joiningDate->lt($today) || $joiningDate->gt($today->copy()->addDays(10))) {
            throw ValidationException::withMessages([
                'joining_date' => ['Joining Date must be today or within the next 10 calendar days.'],
            ]);
        }

        $offer = CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->findOrFail((int) $validated['offer_letter_id']);

        abort_unless($offer->status === 'accepted', 422, 'Candidate creation is available only after the offer is accepted.');

        $application = $offer->application()->firstOrFail();
        $branchIds = $this->authorizedBranchIds($request, $company);
        $branchId = $offer->branch_id ? (int) $offer->branch_id : (int) $application->branch_id;
        if ($branchId && $branchIds !== null && ! in_array($branchId, $branchIds, true)) {
            abort(403, 'You do not have access to this candidate branch.');
        }

        $loi = CandidateLoiSubmission::on('tenant')
            ->where('application_id', $offer->application_id)
            ->where('hiring_approval_id', $offer->hiring_approval_id)
            ->latest('id')
            ->firstOrFail();
        $bgv = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $loi->id)
            ->where('status', 'approved')
            ->latest('id')
            ->first();
        abort_unless($bgv, 422, 'Candidate creation requires an approved BGV case.');
        $candidateName = $loi->identity_verified_name ?: $loi->aadhaar_name ?: $application->full_name;

        $manager = User::on('landlord')
            ->whereKey((int) $validated['reporting_manager_id'])
            ->where('status', 'active')
            ->first();
        abort_unless($manager, 422, 'The selected reporting manager is invalid.');

        $managerHasCompany = $manager->companies()
            ->where('companies.id', $company->id)
            ->wherePivot('status', 'active')
            ->exists();
        abort_unless($managerHasCompany, 422, 'The reporting manager must belong to the selected company.');

        if ($branchIds !== null) {
            $managerAuthorizedQuery = DB::connection('tenant')->table('branch_user_access')
                ->where('company_id', $company->id)
                ->where('user_id', $manager->id)
                ->where('status', 'active');

            if ($branchId) {
                $managerAuthorizedQuery->where('branch_id', $branchId);
            } else {
                $managerAuthorizedQuery->whereIn('branch_id', $branchIds);
            }

            $managerAuthorized = $managerAuthorizedQuery->exists();
            abort_unless($managerAuthorized, 422, 'The reporting manager is not authorized for the selected branch.');
        }

        $loginEmail = $employeeLoginEmailService->reserveForNewCandidate($candidateName, $company);
        $password = $validated['password'];

        try {
            $candidate = DB::connection('tenant')->transaction(function () use (
                $company,
                $offer,
                $application,
                $loi,
                $bgv,
                $validated,
                $email,
                $candidateName,
                $loginEmail,
                $password,
                $manager,
                $request,
                $branchId,
                $hiringWorkflowService
            ): Candidate {
                $existing = Candidate::on('tenant')
                    ->where('offer_letter_id', $offer->id)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    return $existing;
                }

                if (
                    Schema::connection('tenant')->hasTable('employees')
                    && Employee::on('tenant')
                        ->where('company_id', $company->id)
                        ->whereRaw('LOWER(TRIM(email)) = ?', [$loginEmail])
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'login_email' => ['The generated employee login email is already in use. Please try again.'],
                    ]);
                }

                $year = now()->format('Y');
                $sequence = (int) Candidate::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('candidate_code', 'like', "CAND-{$year}-%")
                    ->lockForUpdate()
                    ->count();
                do {
                    $sequence++;
                    $candidateCode = 'CAND-'.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
                } while (Candidate::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('candidate_code', $candidateCode)
                    ->exists());

                $candidate = Candidate::on('tenant')->create([
                    'candidate_code' => $candidateCode,
                    'company_id' => $company->id,
                    'branch_id' => $branchId,
                    'application_id' => $application->id,
                    'loi_submission_id' => $loi->id,
                    'bgv_case_id' => $bgv->id,
                    'offer_letter_id' => $offer->id,
                    'candidate_name' => $candidateName,
                    'email' => $email,
                    'phone' => $validated['phone'],
                    'address' => $validated['address'] ?? $application->current_location,
                    'aadhaar_name' => $loi->aadhaar_name ?: $loi->identity_verified_name,
                    'aadhaar_last_four' => $loi->aadhaar_last_four,
                    'pan_name' => $loi->pan_name,
                    'pan_number' => $loi->pan_number,
                    'experience_years' => (float) $validated['experience_years'],
                    'experience_months' => (int) $validated['experience_months'],
                    'department_id' => (int) $validated['department_id'],
                    'designation_id' => (int) $validated['designation_id'],
                    'grade_id' => $validated['grade_id'] ?? null,
                    'employment_type' => $validated['employment_type'] ?? $offer->offer_type,
                    'proposed_salary' => $offer->annual_ctc ?? $offer->stipend_amount,
                    'currency' => $offer->placeholder_values['currency'] ?? 'INR',
                    'joining_date' => $validated['joining_date'],
                    'reporting_manager_id' => $manager->id,
                    'reporting_manager_email' => $manager->email,
                    'candidate_status' => 'pending',
                    'offer_status' => 'accepted',
                    'bgv_status' => 'approved',
                    'login_email' => $loginEmail,
                    'account_status' => 'activation_pending',
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);

                $employmentFormToken = Str::random(64);
                $employee = Employee::on('tenant')->create([
                    'company_id' => $company->id,
                    'candidate_id' => $candidate->id,
                    'name' => $candidate->candidate_name,
                    'email' => $loginEmail,
                    'personal_email' => $candidate->email,
                    'password' => $password,
                    'must_change_password' => true,
                    'phone' => $validated['phone'],
                    'status' => 'pending',
                    'employment_form_token_hash' => hash('sha256', $employmentFormToken),
                    'employment_form_token_expires_at' => now()->addHours(48),
                ]);

                $hiringWorkflowService->queueCandidateEmploymentFormInvitation(
                    $company,
                    $application,
                    $candidate,
                    $employee,
                    $employmentFormToken
                );

                CandidateJoiningDateHistory::on('tenant')->create([
                    'candidate_id' => $candidate->id,
                    'old_joining_date' => null,
                    'new_joining_date' => $validated['joining_date'],
                    'remarks' => 'Initial joining date.',
                    'changed_by' => $request->user()->id,
                    'changed_at' => now(),
                ]);

                $application->update([
                    'candidate_id' => $candidate->id,
                    'promoted_to_candidate_at' => now(),
                    'updated_by' => $request->user()->id,
                ]);

                return $candidate;
            });
        } catch (Throwable $exception) {
            $employeeLoginEmailService->releaseReservation($loginEmail, $company);
            throw $exception;
        }

        if (Str::lower((string) $candidate->login_email) === $loginEmail) {
            $employeeLoginEmailService->associateWithCandidate($loginEmail, $company, $candidate);
        } else {
            $employeeLoginEmailService->releaseReservation($loginEmail, $company);
        }

        return response()->json([
            'success' => true,
            'message' => 'Candidate created successfully.',
            'data' => [
                'id' => $candidate->id,
                'candidate_code' => $candidate->candidate_code,
                'employee_code' => Employee::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('candidate_id', $candidate->id)
                    ->value('employee_code'),
            ],
        ], 201);
    }

    public function show(
        Request $request,
        EmployeeLoginEmailService $employeeLoginEmailService,
        int $candidateId
    ): JsonResponse {
        $company = $this->resolveCompany($request);
        $this->ensureCandidateTable();

        $candidate = Candidate::on('tenant')
            ->with(['application.department', 'application.designation', 'loiSubmission.documents', 'bgvCase', 'offerLetter', 'grade', 'joiningDateHistories'])
            ->where('company_id', $company->id)
            ->findOrFail($candidateId);

        $branchIds = $this->authorizedBranchIds($request, $company);
        if ($branchIds !== null && ! in_array((int) $candidate->branch_id, $branchIds, true)) {
            abort(403, 'You do not have access to this candidate branch.');
        }

        $manager = $candidate->reporting_manager_id
            ? User::on('landlord')->find($candidate->reporting_manager_id)
            : null;

        $panNumber = $candidate->pan_number;
        $candidateData = $candidate->toArray();
        $candidateData['pan_last_four'] = $panNumber ? substr($panNumber, -4) : null;
        $candidateData['pan_number'] = $panNumber;
        $candidateData['employee_code'] = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->where('candidate_id', $candidate->id)
            ->value('employee_code');
        if ($request->boolean('edit')) {
            $candidateData['suggested_login_email'] = $employeeLoginEmailService
                ->suggestForCandidate($candidate, $company);
        }

        $kycDocuments = collect($candidate->loiSubmission?->documents)
            ->whereIn('document_type', ['identity_verification', 'pan_card'])
            ->unique('document_type')
            ->values();
        $reviewerIds = $kycDocuments
            ->map(fn (CandidateLoiDocument $document): ?int => $document->reviewed_by ?? $document->verified_by)
            ->filter()
            ->unique()
            ->values();
        $reviewerNames = $reviewerIds->isEmpty()
            ? collect()
            : User::query()->whereKey($reviewerIds)->pluck('name', 'id');
        $kycDocuments = $kycDocuments
            ->mapWithKeys(fn (CandidateLoiDocument $document): array => [
                $document->document_type === 'identity_verification' ? 'aadhaar' : 'pan' => [
                    'id' => $document->id,
                    'mime_type' => $document->mime_type,
                    'verification_status' => $document->verification_status,
                    'reviewer_name' => $reviewerNames->get($document->reviewed_by ?? $document->verified_by),
                    'reviewed_at' => ($document->reviewed_at ?? $document->verified_at)?->toIso8601String(),
                    'remarks' => $document->verification_remarks,
                ],
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'candidate' => $candidateData,
                'application' => $candidate->application,
                'loi' => $candidate->loiSubmission,
                'bgv' => $candidate->bgvCase,
                'kyc_documents' => $kycDocuments,
                'offer' => $candidate->offerLetter,
                'offer_has_pdf' => filled($candidate->offerLetter?->pdf_path)
                    && Storage::disk('local')->exists($candidate->offerLetter->pdf_path),
                'grade' => $candidate->grade,
                'reporting_manager' => $manager ? [
                    'id' => $manager->id,
                    'name' => $manager->name,
                    'email' => $manager->email,
                    'designation' => $manager->user_type,
                ] : null,
                'reporting_managers' => $this->reportingManagers(
                    $company,
                    $candidate->branch_id ? (int) $candidate->branch_id : null,
                    $branchIds
                ),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function update(
        UpdateCandidateRequest $request,
        EmployeeLoginEmailService $employeeLoginEmailService,
        int $candidateId
    ): JsonResponse {
        $company = $this->resolveCompany($request);
        $this->ensureCandidateTable();
        $this->ensureEmployeeTable();

        $candidate = Candidate::on('tenant')
            ->where('company_id', $company->id)
            ->findOrFail($candidateId);

        $branchIds = $this->authorizedBranchIds($request, $company);
        if ($branchIds !== null && ! in_array((int) $candidate->branch_id, $branchIds, true)) {
            abort(403, 'You do not have access to this candidate branch.');
        }

        $validated = $request->validated();
        $reportingManager = collect($this->reportingManagers(
            $company,
            $candidate->branch_id ? (int) $candidate->branch_id : null,
            $branchIds
        ))->first(fn (array $manager): bool => (int) $manager['id'] === (int) $validated['reporting_manager_id']);

        if (! $reportingManager) {
            throw ValidationException::withMessages([
                'reporting_manager_id' => ['The selected reporting manager is not available for this candidate.'],
            ]);
        }

        $employee = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->where('candidate_id', $candidate->id)
            ->firstOrFail();

        $previousLoginEmail = Str::lower((string) $candidate->login_email);
        $loginEmail = $employeeLoginEmailService->reserveForCandidate($candidate, $company);

        try {
            DB::connection('tenant')->transaction(function () use (
                $candidate,
                $employee,
                $loginEmail,
                $reportingManager,
                $validated,
                $request
            ): void {
                $candidate->update([
                    'login_email' => $loginEmail,
                    'reporting_manager_id' => $reportingManager['id'],
                    'reporting_manager_email' => $reportingManager['email'],
                    'updated_by' => $request->user()->id,
                ]);

                $employeeUpdates = [
                    'email' => $loginEmail,
                ];
                if (filled($validated['password'] ?? null)) {
                    $employeeUpdates['password'] = $validated['password'];
                    $employeeUpdates['must_change_password'] = true;
                }

                $employee->update($employeeUpdates);
            });
        } catch (Throwable $exception) {
            if ($loginEmail !== $previousLoginEmail) {
                $employeeLoginEmailService->releaseReservation($loginEmail, $company);
            }

            throw $exception;
        }

        $employeeLoginEmailService->associateWithCandidate($loginEmail, $company, $candidate);
        $employeeLoginEmailService->releaseOtherCandidateReservations($candidate, $company, $loginEmail);

        return response()->json([
            'success' => true,
            'message' => 'Candidate updated successfully.',
            'data' => [
                'id' => $candidate->id,
                'candidate_code' => $candidate->candidate_code,
                'login_email' => $loginEmail,
            ],
        ]);
    }

    public function offerPdf(Request $request, int $candidateId, string $action): StreamedResponse
    {
        $company = $this->resolveCompany($request);
        $candidate = Candidate::on('tenant')
            ->where('company_id', $company->id)
            ->findOrFail($candidateId);

        $branchIds = $this->authorizedBranchIds($request, $company);
        if ($branchIds !== null && ! in_array((int) $candidate->branch_id, $branchIds, true)) {
            abort(403, 'You do not have access to this candidate branch.');
        }

        $offer = CandidateOfferLetter::on('tenant')->findOrFail($candidate->offer_letter_id);

        return $this->streamOfferPdf($offer, $action);
    }

    public function offerPdfForOffer(Request $request, int $offerLetterId, string $action): StreamedResponse
    {
        $company = $this->resolveCompany($request);
        $offer = CandidateOfferLetter::on('tenant')
            ->with('application')
            ->where('company_id', $company->id)
            ->findOrFail($offerLetterId);

        $branchIds = $this->authorizedBranchIds($request, $company);
        $branchId = $offer->branch_id ?: $offer->application?->branch_id;
        if ($branchIds !== null && (! $branchId || ! in_array((int) $branchId, $branchIds, true))) {
            abort(403, 'You do not have access to this candidate branch.');
        }

        return $this->streamOfferPdf($offer, $action);
    }

    private function streamOfferPdf(CandidateOfferLetter $offer, string $action): StreamedResponse
    {
        abort_unless(in_array($action, ['view', 'download'], true), 404);
        abort_unless($offer->pdf_path && Storage::disk('local')->exists($offer->pdf_path), 404, 'Offer letter PDF not found.');

        $stream = Storage::disk('local')->readStream($offer->pdf_path);
        abort_if($stream === false, 404, 'Offer letter PDF not found.');

        $filename = 'Offer-Letter-'.$offer->reference.'.pdf';
        $disposition = $action === 'download' ? 'attachment' : 'inline';

        return response()->stream(
            static function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            },
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}
