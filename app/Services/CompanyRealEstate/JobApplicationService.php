<?php

namespace App\Services\CompanyRealEstate;

use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\JobApplication;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class JobApplicationService
{
    /**
     * Ensure the tenant connection is activated for the given company.
     */
    public function ensureTenantContext(Company $company): void
    {
        $company->makeCurrent();
    }

    /**
     * Generate a unique application code scoped to company and year.
     * Format: APP-YYYY-0001-XXXX
     */
    public function generateApplicationCode(Company $company): string
    {
        $this->ensureTenantContext($company);

        $year = date('Y');
        $prefix = "APP-{$year}-";

        $count = JobApplication::query()
            ->where('company_id', $company->id)
            ->where('application_code', 'like', "{$prefix}%")
            ->count();

        $nextNumber = str_pad($count + 1, 4, '0', STR_PAD_LEFT);
        $randomSuffix = strtoupper(Str::random(4));

        $code = "{$prefix}{$nextNumber}-{$randomSuffix}";

        // Ensure uniqueness
        while (JobApplication::query()->where('company_id', $company->id)->where('application_code', $code)->exists()) {
            $randomSuffix = strtoupper(Str::random(4));
            $code = "{$prefix}{$nextNumber}-{$randomSuffix}";
        }

        return $code;
    }

    /**
     * Get summary metrics for cards above the listing.
     */
    public function getApplicationStats(Company $company): array
    {
        $this->ensureTenantContext($company);

        $base = JobApplication::query()->where('company_id', $company->id);

        $total = (clone $base)->count();

        $shortlisted = (clone $base)
            ->where(function ($q) {
                $q->where('application_status', 'shortlisted')
                    ->orWhere('current_stage', 'shortlisted');
            })->count();

        $screening = (clone $base)
            ->where(function ($q) {
                $q->whereIn('application_status', ['submitted', 'screening', 'pending', 'new'])
                    ->orWhere('current_stage', 'screening');
            })->count();

        $interview = (clone $base)
            ->where(function ($q) {
                $q->where('application_status', 'interview')
                    ->orWhere('current_stage', 'interview');
            })->count();

        $hired = (clone $base)
            ->where(function ($q) {
                $q->whereIn('application_status', ['hired', 'offered', 'approved'])
                    ->orWhere('current_stage', 'hired');
            })->count();

        $rejected = (clone $base)
            ->where('application_status', 'rejected')
            ->count();

        return [
            'total' => $total,
            'shortlisted' => $shortlisted,
            'screening' => $screening,
            'interview' => $interview,
            'hired' => $hired,
            'rejected' => $rejected,
        ];
    }

    /**
     * Get paginated job applications with rich filters.
     */
    public function getApplications(Company $company, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $this->ensureTenantContext($company);

        $query = JobApplication::query()
            ->where('company_id', $company->id)
            ->with([
                'company:id,name,code',
                'branch:id,name,code',
                'department:id,name,department_code',
                'designation:id,name,designation_code',
                'documents',
                'interviewSchedules:id,application_id,round_type,status,round_status,scheduled_at,expires_at',
            ]);

        // Search filter
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $term = "%{$search}%";
                $q->where('application_code', 'like', $term)
                    ->orWhere('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhereRaw("CONCAT(first_name, ' ', COALESCE(last_name, '')) LIKE ?", [$term])
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('current_location', 'like', $term)
                    ->orWhere('highest_qualification', 'like', $term);
            });
        }

        // Status filter
        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('application_status', $filters['status']);
        }

        // Stage filter
        if (! empty($filters['stage']) && $filters['stage'] !== 'all') {
            $query->where('current_stage', $filters['stage']);
        }

        // Department filter
        if (! empty($filters['department_id']) && $filters['department_id'] !== 'all') {
            $query->where('department_id', (int) $filters['department_id']);
        }

        // Branch filter
        if (! empty($filters['branch_id']) && $filters['branch_id'] !== 'all') {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        // Order
        $query->orderBy('id', 'desc');

        return $query->paginate($perPage);
    }

    /**
     * Retrieve single job application by ID.
     */
    public function getById(Company $company, int $id): JobApplication
    {
        $this->ensureTenantContext($company);

        $application = JobApplication::query()
            ->where('company_id', $company->id)
            ->with([
                'company:id,name,code',
                'branch:id,name,code',
                'department:id,name,department_code',
                'designation:id,name,designation_code,department_id',
                'documents',
                'interviewSchedules:id,application_id,round_type,status,round_status,scheduled_at,expires_at',
            ])
            ->findOrFail($id);

        // Auto-resolve missing department_id from associated designation if available
        if (empty($application->department_id) && $application->designation?->department_id) {
            $application->department_id = $application->designation->department_id;
            try {
                JobApplication::where('id', $application->id)->update([
                    'department_id' => $application->department_id,
                ]);
            } catch (\Throwable $e) {
            }

            if (! $application->department) {
                $dept = Department::find($application->department_id);
                if ($dept) {
                    $application->setRelation('department', $dept);
                }
            }
        }

        return $application;
    }

    /**
     * Create a new job application.
     */
    public function createApplication(Company $company, array $data, ?int $userId = null): JobApplication
    {
        $this->ensureTenantContext($company);

        $data['company_id'] = $company->id;
        $data['created_by'] = $userId;
        $data['updated_by'] = $userId;
        $data['branch_id'] = $data['branch_id'] ?? 0;

        // Auto-assign department_id if missing or empty but designation_id is provided
        if (empty($data['department_id']) && ! empty($data['designation_id'])) {
            $desig = Designation::find($data['designation_id']);
            if ($desig && $desig->department_id) {
                $data['department_id'] = $desig->department_id;
            }
        }

        // Auto-assign department_id if missing but designation_id is provided
        if (empty($data['department_id']) && ! empty($data['designation_id'])) {
            $desig = Designation::find($data['designation_id']);
            if ($desig && $desig->department_id) {
                $data['department_id'] = $desig->department_id;
            }
        }

        if (empty($data['application_code'])) {
            $data['application_code'] = $this->generateApplicationCode($company);
        }

        if (empty($data['submitted_at'])) {
            $data['submitted_at'] = now();
        }

        if (empty($data['application_status'])) {
            $data['application_status'] = 'submitted';
        }

        if (empty($data['current_stage'])) {
            $data['current_stage'] = 'screening';
        }

        if ($data['application_status'] === 'shortlisted' && empty($data['shortlisted_at'])) {
            $data['shortlisted_at'] = now();
        }

        $application = JobApplication::create($data);

        return $this->getById($company, $application->id);
    }

    /**
     * Update an existing job application.
     */
    public function updateApplication(Company $company, int $id, array $data, ?int $userId = null): JobApplication
    {
        $this->ensureTenantContext($company);

        $application = JobApplication::query()
            ->where('company_id', $company->id)
            ->findOrFail($id);

        $data['updated_by'] = $userId;
        if (array_key_exists('branch_id', $data) && $data['branch_id'] === null) {
            $data['branch_id'] = 0;
        }

        // Auto-assign department_id if missing or empty but designation_id is provided
        if (empty($data['department_id']) && ! empty($data['designation_id'])) {
            $desig = Designation::find($data['designation_id']);
            if ($desig && $desig->department_id) {
                $data['department_id'] = $desig->department_id;
            }
        }

        if (isset($data['application_status']) && $data['application_status'] === 'shortlisted' && ! $application->shortlisted_at) {
            $data['shortlisted_at'] = now();
        }

        $application->update($data);

        return $this->getById($company, $application->id);
    }

    /**
     * Update application status and optional stage.
     */
    public function updateStatus(Company $company, int $id, string $status, ?string $stage = null, ?string $remarks = null, ?int $userId = null): JobApplication
    {
        $this->ensureTenantContext($company);

        $application = JobApplication::query()
            ->where('company_id', $company->id)
            ->findOrFail($id);

        $updates = [
            'application_status' => $status,
            'updated_by' => $userId,
        ];

        if ($stage !== null) {
            $updates['current_stage'] = $stage;
        }

        if ($remarks !== null) {
            $updates['screening_remarks'] = $remarks;
        }

        if ($status === 'shortlisted' && ! $application->shortlisted_at) {
            $updates['shortlisted_at'] = now();
        }

        $application->update($updates);

        return $this->getById($company, $application->id);
    }

    /**
     * Soft delete an application.
     */
    public function deleteApplication(Company $company, int $id): bool
    {
        $this->ensureTenantContext($company);

        $application = JobApplication::query()
            ->where('company_id', $company->id)
            ->findOrFail($id);

        return (bool) $application->delete();
    }
}
