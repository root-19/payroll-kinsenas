<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Between a code update and its migration, the payroll pages say what to do
 * instead of failing.
 */
class EnsurePayrollTables
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // The last table of the last migration.
        return Schema::hasTable('payroll_loan_entries')
            ? $next($request)
            : Inertia::render('payroll/not-ready')->toResponse($request);
    }
}
