<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\Designation\StoreDesignationRequest;
use App\Http\Requests\CompanyRealEstate\Designation\UpdateDesignationRequest;
use App\Models\Company;
use App\Models\Designation;
use App\Models\Grade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DesignationController extends Controller
{
    /**
     * Resolve the active company from request headers, inputs, or user context.
     */
    protected function resolveCompany(Request $request): ?Company
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }

        $companyId = $request->header('X-Company-Id')
            ?? $request->input('company_id')
            ?? $request->query('company_id');

        $isSuperAdmin = $user->user_type === 'Super Admin';

        if ($companyId) {
            $company = Company::find($companyId);

            if ($company) {
                if ($isSuperAdmin) {
                    $company->makeCurrent();

                    return $company;
                }

                $hasAccess = $user->companies()
                    ->where('companies.id', $company->id)
                    ->exists();

                if ($hasAccess) {
                    $company->makeCurrent();

                    return $company;
                }
            }
        }

        // If user belongs to companies, use the default or first active one
        $userCompany = $user->companies()
            ->where('companies.status', 'active')
            ->orderByDesc('company_user_access.is_default')
            ->first() ?? $user->companies()->first();

        if ($userCompany) {
            $userCompany->makeCurrent();

            return $userCompany;
        }

        // Super Admin fallback to first active company
        if ($isSuperAdmin) {
            $company = Company::where('status', 'active')->first() ?? Company::first();
            $company?->makeCurrent();

            return $company;
        }

        return null;
    }

    /**
     * Auto-generate a unique designation code (e.g. DES-001) scoped per company.
     */
    public static function generateDesignationCode(?int $companyId = null): string
    {
        $query = Designation::where('designation_code', 'like', 'DES-%');
        if ($companyId) {
            $query->where('company_id', $companyId);
        }

        $lastDesignation = $query->orderBy('id', 'desc')->first();

        $nextNumber = 1;
        if ($lastDesignation && preg_match('/DES-(\d+)/', $lastDesignation->designation_code, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $countQuery = Designation::query();
            if ($companyId) {
                $countQuery->where('company_id', $companyId);
            }
            $nextNumber = $countQuery->count() + 1;
        }

        $code = sprintf('DES-%03d', $nextNumber);

        $existsQuery = function ($c) use ($companyId) {
            $q = Designation::where('designation_code', $c);
            if ($companyId) {
                $q->where('company_id', $companyId);
            }

            return $q->exists();
        };

        while ($existsQuery($code)) {
            $nextNumber++;
            $code = sprintf('DES-%03d', $nextNumber);
        }

        return $code;
    }

    /**
     * Auto-generate a unique slug from designation name scoped per company.
     */
    public static function generateUniqueSlug(string $name, ?int $ignoreId = null, ?int $companyId = null): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'desig';
        }

        $slug = $base;
        $counter = 1;

        $query = Designation::where('slug', $slug);
        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }
        if ($companyId) {
            $query->where('company_id', $companyId);
        }

        while ($query->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;

            $query = Designation::where('slug', $slug);
            if ($ignoreId) {
                $query->where('id', '!=', $ignoreId);
            }
            if ($companyId) {
                $query->where('company_id', $companyId);
            }
        }

        return $slug;
    }

    /**
     * Return next auto-generated designation code.
     */
    public function nextCode(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $companyId = $company?->id;

        return response()->json([
            'success' => true,
            'code' => self::generateDesignationCode($companyId),
            'company_id' => $companyId,
            'industry' => $company?->industry,
        ]);
    }

    /**
     * Display a listing of designations.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 10);
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $departmentId = $request->query('department_id');

        $company = $this->resolveCompany($request);
        $companyId = $company ? $company->id : ($request->query('company_id') ?? $request->header('X-Company-Id'));

        $query = Designation::with([
            'department:id,name,department_code',
            'company:id,name,code,industry',
        ]);

        if (! empty($companyId)) {
            $query->where('company_id', $companyId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $term = '%'.strtolower($search).'%';
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(designation_code) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(slug) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(industry, "")) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(description, "")) LIKE ?', [$term]);
            });
        }

        if (! empty($status) && $status !== 'all') {
            $query->where('status', $status);
        }

        if (! empty($departmentId) && $departmentId !== 'all') {
            $query->where('department_id', $departmentId);
        }

        $query->orderBy('id', 'desc');

        $designations = $query->paginate($perPage);
        if ($company) {
            $this->attachGradeAssignments($designations->getCollection());
        }

        return response()->json([
            'success' => true,
            'message' => 'Designations retrieved successfully.',
            'data' => $designations->items(),
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
                'industry' => $company->industry,
            ] : null,
            'pagination' => [
                'current_page' => $designations->currentPage(),
                'last_page' => $designations->lastPage(),
                'per_page' => $designations->perPage(),
                'total' => $designations->total(),
            ],
        ]);
    }

    /**
     * Store a newly created designation.
     */
    public function store(StoreDesignationRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $company = $this->resolveCompany($request);

        if (! $company && $request->input('company_id')) {
            $company = Company::find($request->input('company_id'));
            $company?->makeCurrent();
        }

        // Ensure authenticated company ID and industry are attached
        $companyId = $company ? $company->id : ($validated['company_id'] ?? null);
        if (! $companyId && ! empty($validated['company_id'])) {
            $companyId = (int) $validated['company_id'];
        }
        $validated['company_id'] = $companyId;

        if ($company && $company->industry) {
            $validated['industry'] = $company->industry;
        } elseif (empty($validated['industry']) && $request->input('industry')) {
            $validated['industry'] = $request->input('industry');
        }

        if (empty($validated['designation_code'])) {
            $validated['designation_code'] = self::generateDesignationCode($companyId);
        }

        if (empty($validated['slug'])) {
            $validated['slug'] = self::generateUniqueSlug($validated['name'], null, $companyId);
        }

        $grade = $this->resolveGrade(
            $company,
            (int) $validated['department_id'],
            (int) $validated['grade_id']
        );
        unset($validated['grade_id']);

        $designation = Designation::create($validated);
        $this->syncGradeAssignment($designation->id, $grade->id);
        $designation->load(['department:id,name,department_code', 'company:id,name,code,industry']);
        $this->attachGradeAssignments(collect([$designation]));

        return response()->json([
            'success' => true,
            'message' => 'Designation created successfully.',
            'data' => $designation,
        ], 201);
    }

    /**
     * Display the specified designation.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $designation = Designation::with([
            'department:id,name,department_code',
            'company:id,name,code,industry',
        ])->findOrFail($id);

        $company ??= $designation->company;
        if ($company) {
            $company->makeCurrent();
            $this->attachGradeAssignments(collect([$designation]));
        }

        return response()->json([
            'success' => true,
            'message' => 'Designation retrieved successfully.',
            'data' => $designation,
        ]);
    }

    /**
     * Update the specified designation.
     */
    public function update(UpdateDesignationRequest $request, int $id): JsonResponse
    {
        $designation = Designation::findOrFail($id);
        $company = $this->resolveCompany($request);

        $validated = $request->validated();

        $companyId = $company ? $company->id : ($validated['company_id'] ?? $designation->company_id);
        if (! empty($companyId)) {
            $validated['company_id'] = $companyId;
        }

        if ($company && $company->industry) {
            $validated['industry'] = $company->industry;
        } elseif (empty($validated['industry']) && $designation->industry) {
            $validated['industry'] = $designation->industry;
        }

        if (empty($validated['designation_code'])) {
            $validated['designation_code'] = $designation->designation_code;
        }

        if (empty($validated['slug'])) {
            $validated['slug'] = self::generateUniqueSlug($validated['name'], $id, $companyId);
        }

        $company ??= $designation->company;
        $grade = $this->resolveGrade(
            $company,
            (int) $validated['department_id'],
            (int) $validated['grade_id']
        );
        unset($validated['grade_id']);

        $designation->update($validated);
        $this->syncGradeAssignment($designation->id, $grade->id);
        $designation->load(['department:id,name,department_code', 'company:id,name,code,industry']);
        $this->attachGradeAssignments(collect([$designation]));

        return response()->json([
            'success' => true,
            'message' => 'Designation updated successfully.',
            'data' => $designation,
        ]);
    }

    /**
     * Update designation status (active / inactive).
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $designation = Designation::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ]);

        $designation->update(['status' => $validated['status']]);

        return response()->json([
            'success' => true,
            'message' => 'Designation status updated to '.$validated['status'].' successfully.',
            'data' => $designation,
        ]);
    }

    /**
     * Remove the specified designation.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $designation = Designation::findOrFail($id);
        $company = $this->resolveCompany($request) ?? $designation->company;

        $designation->delete();
        if ($company) {
            $company->makeCurrent();
            DB::connection('tenant')
                ->table('grade_designations')
                ->where('designation_id', $id)
                ->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Designation deleted successfully.',
        ]);
    }

    /**
     * Resolve a grade that belongs to the selected company and department.
     */
    private function resolveGrade(?Company $company, int $departmentId, int $gradeId): Grade
    {
        if (! $company) {
            throw ValidationException::withMessages([
                'grade_id' => ['Please select a grade from the active company.'],
            ]);
        }

        $company->makeCurrent();

        $grade = Grade::query()
            ->where('company_id', $company->id)
            ->where('department_id', $departmentId)
            ->find($gradeId);

        if (! $grade) {
            throw ValidationException::withMessages([
                'grade_id' => ['The selected grade does not belong to this company and department.'],
            ]);
        }

        return $grade;
    }

    /**
     * Store the single selected grade in the tenant-side pivot table.
     */
    private function syncGradeAssignment(int $designationId, int $gradeId): void
    {
        $connection = DB::connection('tenant');

        $connection->transaction(function () use ($connection, $designationId, $gradeId): void {
            $connection->table('grade_designations')
                ->where('designation_id', $designationId)
                ->delete();

            $connection->table('grade_designations')->insert([
                'grade_id' => $gradeId,
                'designation_id' => $designationId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * Attach grade data without joining landlord and tenant databases.
     *
     * @param  Collection<int, Designation>  $designations
     */
    private function attachGradeAssignments(Collection $designations): void
    {
        if ($designations->isEmpty()) {
            return;
        }

        $assignments = DB::connection('tenant')
            ->table('grade_designations')
            ->whereIn('designation_id', $designations->pluck('id'))
            ->orderByDesc('id')
            ->get(['designation_id', 'grade_id'])
            ->unique('designation_id');

        $grades = Grade::query()
            ->whereIn('id', $assignments->pluck('grade_id')->unique())
            ->get(['id', 'grade_code', 'grade_name'])
            ->keyBy('id');

        $gradeIdsByDesignation = $assignments->pluck('grade_id', 'designation_id');

        foreach ($designations as $designation) {
            $grade = $grades->get($gradeIdsByDesignation->get($designation->id));

            $designation->setAttribute('grade', $grade ? [
                'id' => $grade->id,
                'grade_code' => $grade->grade_code,
                'grade_name' => $grade->grade_name,
            ] : null);
        }
    }
}
