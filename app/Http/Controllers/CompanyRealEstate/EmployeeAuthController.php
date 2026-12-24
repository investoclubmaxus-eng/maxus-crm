<?php

namespace App\Http\Controllers\CompanyRealEstate;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRealEstate\ChangeEmployeePasswordRequest;
use App\Http\Requests\CompanyRealEstate\EmployeeLoginRequest;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeAccessToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployeeAuthController extends Controller
{
    public function login(EmployeeLoginRequest $request): JsonResponse
    {
        $company = $request->attributes->get('employee_company');
        abort_unless($company instanceof Company, 500, 'Employee company context is unavailable.');

        $credentials = $request->validated();
        $employee = Employee::on('tenant')
            ->where('company_id', $company->id)
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim($credentials['email']))])
            ->whereIn('status', ['pending', 'in_progress', 'active'])
            ->first();

        if (! $employee || ! Hash::check($credentials['password'], $employee->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $plainTextToken = Str::random(80);
        EmployeeAccessToken::on('tenant')->create([
            'employee_id' => $employee->id,
            'token_hash' => hash('sha256', $plainTextToken),
            'expires_at' => now()->addHours(12),
        ]);
        $employee->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'message' => 'Login successful.',
            'token' => $plainTextToken,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'user_type' => 'Employee',
                'status' => $employee->status,
                'must_change_password' => $employee->must_change_password,
            ],
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $employee = $request->user();
        abort_unless($employee instanceof Employee, 401, 'Unauthenticated.');

        $candidate = Candidate::on('tenant')
            ->with(['application.department', 'application.designation'])
            ->whereKey($employee->candidate_id)
            ->first();

        return response()->json([
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'status' => $employee->status,
                'must_change_password' => $employee->must_change_password,
                'last_login_at' => $employee->last_login_at?->toIso8601String(),
            ],
            'profile' => $candidate ? [
                'phone' => $candidate->phone,
                'department' => $candidate->application?->department?->name,
                'designation' => $candidate->application?->designation?->name,
                'joining_date' => $candidate->joining_date?->toDateString(),
                'employment_type' => $candidate->employment_type,
            ] : null,
        ]);
    }

    public function changePassword(ChangeEmployeePasswordRequest $request): JsonResponse
    {
        $employee = $request->user();
        abort_unless($employee instanceof Employee, 401, 'Unauthenticated.');

        $validated = $request->validated();
        if (! Hash::check($validated['current_password'], $employee->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        DB::connection('tenant')->transaction(function () use ($employee, $validated, $request): void {
            $employee->forceFill([
                'password' => $validated['password'],
                'must_change_password' => false,
            ])->save();

            $accessToken = $request->attributes->get('employee_access_token');
            if ($accessToken instanceof EmployeeAccessToken) {
                EmployeeAccessToken::on('tenant')
                    ->where('employee_id', $employee->id)
                    ->where('id', '!=', $accessToken->id)
                    ->delete();
            }
        });

        return response()->json([
            'message' => 'Your password has been changed successfully.',
            'must_change_password' => false,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $accessToken = $request->attributes->get('employee_access_token');
        abort_unless($accessToken instanceof EmployeeAccessToken, 401, 'Unauthenticated.');

        $accessToken->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }
}
