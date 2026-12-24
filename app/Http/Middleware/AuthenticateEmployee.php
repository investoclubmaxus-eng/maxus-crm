<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use App\Models\EmployeeAccessToken;
use Closure;
use Illuminate\Http\Request;

class AuthenticateEmployee
{
    public function handle(Request $request, Closure $next): mixed
    {
        $companyId = $request->attributes->get('employee_company')?->id;
        $plainTextToken = $request->bearerToken();

        abort_unless($companyId && $plainTextToken, 401, 'Unauthenticated.');

        $accessToken = EmployeeAccessToken::on('tenant')
            ->where('token_hash', hash('sha256', $plainTextToken))
            ->where('expires_at', '>', now())
            ->first();

        abort_unless($accessToken, 401, 'Unauthenticated.');

        $employee = Employee::on('tenant')
            ->whereKey($accessToken->employee_id)
            ->where('company_id', $companyId)
            ->whereIn('status', ['pending', 'in_progress', 'active'])
            ->first();

        abort_unless($employee, 401, 'Unauthenticated.');

        $accessToken->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('employee_access_token', $accessToken);
        $request->setUserResolver(static fn (): Employee => $employee);

        return $next($request);
    }
}
