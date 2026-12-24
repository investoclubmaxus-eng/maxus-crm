<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmployeePasswordChanged
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $employee = $request->user();

        if ($employee instanceof Employee && $employee->must_change_password) {
            return response()->json([
                'message' => 'Change your temporary password before continuing.',
                'must_change_password' => true,
            ], 423);
        }

        return $next($request);
    }
}
