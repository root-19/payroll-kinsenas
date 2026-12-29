<?php

namespace App\Http\Middleware;

use App\Support\Portal\PortalAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The portal shows the records of the signed-in employee, so owners have
 * nothing to see there.
 */
class EnsurePortalEmployee
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user !== null && PortalAccess::allows($user), 403);

        return $next($request);
    }
}
