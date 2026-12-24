<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class EnsureEmployeeTenant
{
    public function handle(Request $request, Closure $next): mixed
    {
        $companyCode = $request->input('company_code', $request->header('X-Company-Code'));
        $validated = Validator::make(
            ['company_code' => $companyCode],
            ['company_code' => ['required', 'string', 'max:100']]
        )->validate();

        $company = Company::on('landlord')
            ->whereRaw('LOWER(code) = ?', [Str::lower(trim($validated['company_code']))])
            ->where('status', 'active')
            ->first();

        abort_unless($company, 404, 'The company code is invalid or inactive.');

        abort_unless(
            filled($company->database),
            503,
            'The selected company does not have a tenant database configured.'
        );

        $company->makeCurrent();

        abort_unless(
            Schema::connection('tenant')->hasTable('employees')
            && Schema::connection('tenant')->hasTable('employee_access_tokens')
            && Schema::connection('tenant')->hasColumn('employees', 'must_change_password'),
            503,
            'Employee login is not configured for this company.'
        );

        $request->attributes->set('employee_company', $company);

        return $next($request);
    }
}
