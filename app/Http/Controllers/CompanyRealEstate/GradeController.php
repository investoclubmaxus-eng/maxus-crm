<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\Grade\StoreGradeRequest;
use App\Http\Requests\CompanyRealEstate\Grade\UpdateGradeRequest;
use App\Models\Company;
use App\Models\Grade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GradeController extends Controller
{
    /**
     * Resolve the active company from request headers, inputs, or user context,
     * and switch to tenant database.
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
            $c = Company::where('status', 'active')->first() ?? Company::first();
            if ($c) {
                $c->makeCurrent();

                return $c;
            }
        }

        return null;
    }

    /**
     * Auto-generate a unique grade code (e.g. GRD-001) scoped per company.
     */
    public static function generateGradeCode(?int $companyId = null): string
    {
        $query = Grade::where('grade_code', 'like', 'GRD-%');
        if ($companyId) {
            $query->where('company_id', $companyId);
        }

        $lastGrade = $query->orderBy('id', 'desc')->first();

        $nextNumber = 1;
        if ($lastGrade && preg_match('/GRD-(\d+)/', $lastGrade->grade_code, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $countQuery = Grade::query();
            if ($companyId) {
                $countQuery->where('company_id', $companyId);
            }
            $nextNumber = $countQuery->count() + 1;
        }

        $code = sprintf('GRD-%03d', $nextNumber);

        $existsQuery = function ($c) use ($companyId) {
            $q = Grade::where('grade_code', $c);
            if ($companyId) {
                $q->where('company_id', $companyId);
            }

            return $q->exists();
        };

        while ($existsQuery($code)) {
            $nextNumber++;
            $code = sprintf('GRD-%03d', $nextNumber);
        }

        return $code;
    }

    /**
     * Return next auto-generated grade code.
     */
    public function nextCode(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $companyId = $company?->id;

        return response()->json([
            'success' => true,
            'code' => self::generateGradeCode($companyId),
            'company_id' => $companyId,
        ]);
    }

    /**
     * Display a listing of grades with stats and filters.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 10);
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $departmentId = $request->query('department_id');

        $company = $this->resolveCompany($request);
        $companyId = $company ? $company->id : ($request->query('company_id') ?? $request->header('X-Company-Id'));

        // Determine fully-qualified pivot and designations table for cross-DB queries
        $tenantDb = config('database.connections.tenant.database');
        $landlordDb = config('database.connections.landlord.database');
        $pivotTable = $tenantDb ? "{$tenantDb}.grade_designations" : 'grade_designations';
        $desigTable = $landlordDb ? "{$landlordDb}.designations" : 'designations';

        $query = Grade::with([
            'department:id,name,department_code',
            'company:id,name,code',
            'designations' => function ($q) {
                $q->select('designations.id', 'designations.name', 'designations.designation_code', 'designations.department_id')
                    ->with('department:id,name,department_code');
            },
        ])->withCount('designations');

        if (! empty($companyId)) {
            $query->where('company_id', $companyId);
        }

        if ($search !== '') {
            $term = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($term, $pivotTable, $desigTable) {
                $q->whereRaw('LOWER(grade_name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(grade_code) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(description, "")) LIKE ?', [$term])
                    ->orWhereIn('id', function ($sub) use ($term, $pivotTable, $desigTable) {
                        $sub->select('gd.grade_id')
                            ->from("{$pivotTable} as gd")
                            ->join("{$desigTable} as d", 'd.id', '=', 'gd.designation_id')
                            ->whereRaw('LOWER(d.name) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(d.designation_code) LIKE ?', [$term]);
                    });
            });
        }

        if (! empty($status) && $status !== 'all') {
            $query->where('status', $status);
        }

        if (! empty($departmentId) && $departmentId !== 'all') {
            $deptId = (int) $departmentId;
            $query->where(function ($q) use ($deptId, $pivotTable, $desigTable) {
                $q->where('department_id', $deptId)
                    ->orWhereIn('id', function ($sub) use ($deptId, $pivotTable, $desigTable) {
                        $sub->select('gd.grade_id')
                            ->from("{$pivotTable} as gd")
                            ->join("{$desigTable} as d", 'd.id', '=', 'gd.designation_id')
                            ->where('d.department_id', $deptId);
                    });
            });
        }

        // Calculate stats scoped to company
        $statsQuery = Grade::query();
        if (! empty($companyId)) {
            $statsQuery->where('company_id', $companyId);
        }
        $totalGrades = (clone $statsQuery)->count();
        $activeGrades = (clone $statsQuery)->where('status', 'active')->count();
        $inactiveGrades = (clone $statsQuery)->where('status', 'inactive')->count();

        $query->orderBy('id', 'desc');
        $grades = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Grades retrieved successfully.',
            'data' => $grades->items(),
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
            ] : null,
            'stats' => [
                'total' => $totalGrades,
                'active' => $activeGrades,
                'inactive' => $inactiveGrades,
            ],
            'pagination' => [
                'current_page' => $grades->currentPage(),
                'last_page' => $grades->lastPage(),
                'per_page' => $grades->perPage(),
                'total' => $grades->total(),
            ],
        ]);
    }

    /**
     * Store a newly created grade.
     */
    public function store(StoreGradeRequest $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validated();

        $companyId = $company ? $company->id : ($validated['company_id'] ?? null);
        if (! $companyId && ! empty($validated['company_id'])) {
            $companyId = (int) $validated['company_id'];
        }
        $validated['company_id'] = $companyId;

        if (empty($validated['grade_code'])) {
            $validated['grade_code'] = self::generateGradeCode($companyId);
        }

        // Map name to grade_name
        $validated['grade_name'] = $validated['grade_name'] ?? $validated['name'] ?? '';

        $designationIds = $validated['designation_ids'] ?? [];
        unset($validated['designation_ids'], $validated['slug'], $validated['name']);

        $grade = Grade::create($validated);

        if (! empty($designationIds)) {
            $grade->designations()->sync($designationIds);
        }

        $grade->load([
            'department:id,name,department_code',
            'company:id,name,code',
            'designations' => function ($q) {
                $q->select('designations.id', 'designations.name', 'designations.designation_code', 'designations.department_id')
                    ->with('department:id,name,department_code');
            },
        ])->loadCount('designations');

        return response()->json([
            'success' => true,
            'message' => 'Grade created successfully.',
            'data' => $grade,
        ], 201);
    }

    /**
     * Display the specified grade.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $this->resolveCompany($request);

        $grade = Grade::with([
            'department:id,name,department_code',
            'company:id,name,code',
            'designations' => function ($q) {
                $q->select('designations.id', 'designations.name', 'designations.designation_code', 'designations.department_id', 'designations.status')
                    ->with('department:id,name,department_code');
            },
        ])->withCount('designations')->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Grade retrieved successfully.',
            'data' => $grade,
        ]);
    }

    /**
     * Update the specified grade.
     */
    public function update(UpdateGradeRequest $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $grade = Grade::findOrFail($id);

        $validated = $request->validated();

        $companyId = $company ? $company->id : ($validated['company_id'] ?? $grade->company_id);
        if (! empty($companyId)) {
            $validated['company_id'] = $companyId;
        }

        if (empty($validated['grade_code'])) {
            $validated['grade_code'] = $grade->grade_code;
        }

        // Map name to grade_name
        if (isset($validated['name']) || isset($validated['grade_name'])) {
            $validated['grade_name'] = $validated['grade_name'] ?? $validated['name'];
        }

        $designationIds = $validated['designation_ids'] ?? null;
        unset($validated['designation_ids'], $validated['slug'], $validated['name']);

        $grade->update($validated);

        if ($designationIds !== null) {
            $grade->designations()->sync($designationIds);
        }

        $grade->load([
            'department:id,name,department_code',
            'company:id,name,code',
            'designations' => function ($q) {
                $q->select('designations.id', 'designations.name', 'designations.designation_code', 'designations.department_id')
                    ->with('department:id,name,department_code');
            },
        ])->loadCount('designations');

        return response()->json([
            'success' => true,
            'message' => 'Grade updated successfully.',
            'data' => $grade,
        ]);
    }

    /**
     * Update grade status (active / inactive).
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $this->resolveCompany($request);
        $grade = Grade::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ]);

        $grade->update(['status' => $validated['status']]);

        return response()->json([
            'success' => true,
            'message' => 'Grade status updated to '.$validated['status'].' successfully.',
            'data' => $grade,
        ]);
    }

    /**
     * Remove the specified grade.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->resolveCompany($request);
        $grade = Grade::findOrFail($id);

        $grade->designations()->detach();
        $grade->delete();

        return response()->json([
            'success' => true,
            'message' => 'Grade deleted successfully.',
        ]);
    }
}
