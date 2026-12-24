<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\EmployeeCodeSetting;
use App\Models\User;
use App\Services\CompanyRealEstate\EmployeeCodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeCodeSettingsController extends Controller
{
    public function show(Request $request, EmployeeCodeGenerator $employeeCodeGenerator): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $settings = EmployeeCodeSetting::on('tenant')
            ->where('company_id', $company->id)
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'configured' => (bool) $settings?->is_active,
                'settings' => $settings?->only([
                    'code_prefix',
                    'next_number',
                    'number_padding',
                    'is_active',
                ]),
                'preview' => $employeeCodeGenerator->preview($company),
            ],
        ]);
    }

    public function update(Request $request, EmployeeCodeGenerator $employeeCodeGenerator): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $validated = $request->validate([
            'code_prefix' => ['required', 'string', 'max:30', 'regex:/\A[A-Za-z]+\z/'],
        ], [
            'code_prefix.regex' => 'Employee Code Prefix may contain English letters only.',
        ]);

        $now = now();
        DB::connection('tenant')->transaction(function () use ($company, $validated, $now): void {
            $settings = EmployeeCodeSetting::on('tenant')
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->first();

            if ($settings) {
                $settings->update([
                    'code_prefix' => strtoupper($validated['code_prefix']),
                    'is_active' => true,
                    'updated_at' => $now,
                ]);

                return;
            }

            EmployeeCodeSetting::on('tenant')->create([
                'company_id' => $company->id,
                'code_prefix' => strtoupper($validated['code_prefix']),
                'next_number' => 1,
                'number_padding' => 4,
                'is_active' => true,
            ]);
        });

        $settings = EmployeeCodeSetting::on('tenant')
            ->where('company_id', $company->id)
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'message' => 'Employee code settings saved successfully.',
            'data' => [
                'configured' => (bool) $settings->is_active,
                'settings' => $settings->only([
                    'code_prefix',
                    'next_number',
                    'number_padding',
                    'is_active',
                ]),
                'preview' => $employeeCodeGenerator->preview($company),
            ],
        ]);
    }

    private function resolveCompany(Request $request): Company
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');
        abort_unless(in_array($user->user_type, ['Admin', 'Super Admin'], true), 403);

        $companyId = $request->header('X-Company-Id')
            ?? $request->input('company_id')
            ?? $request->query('company_id');

        if ($user->user_type === 'Super Admin') {
            $company = Company::query()
                ->where('status', 'active')
                ->when($companyId, fn ($query) => $query->whereKey($companyId))
                ->first();

            abort_unless($company, 404, 'Selected company not found or inactive.');
        } else {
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
        }

        $company->makeCurrent();

        return $company;
    }
}
