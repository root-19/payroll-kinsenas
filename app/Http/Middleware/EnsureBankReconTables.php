<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Between a code update and its migration, the bank record pages say what to
 * do instead of failing.
 */
class EnsureBankReconTables
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // The column of the latest migration.
        return Schema::hasColumn('bank_transactions', 'description_match')
            ? $next($request)
            : Inertia::render('bank-recon/not-ready')->toResponse($request);
    }
}
