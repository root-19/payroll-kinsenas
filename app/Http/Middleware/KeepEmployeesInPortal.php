<?php

namespace App\Http\Middleware;

use App\Support\Portal\PortalAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Employees only reach the portal and their own sign-in settings. Every other
 * route that needs a login is closed to them, also ones added later.
 */
class KeepEmployeesInPortal
{
    private const array ALLOWED = [
        'portal.*', 'logout', 'security.edit', 'user-password.update', 'appearance.edit',
        'password.confirm', 'password.confirm.store', 'password.confirmation',
        'two-factor.*', 'passkey.*',
    ];

    /** Owner pages that have a page of their own in the portal. */
    private const array MOVED = ['dashboard' => 'portal.dashboard', 'profile.edit' => 'portal.profile.edit'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $route = $request->route();

        if ($user === null || ! $user->isEmployee() || ! $route instanceof Route || $route->named('logout')) {
            return $next($request);
        }

        // Also ends sessions that were open when access was taken away.
        if (! PortalAccess::allows($user)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort_if($request->expectsJson(), 401);

            return to_route('login')->with('status', __('This account no longer has access. Ask your HR contact if you think this is a mistake.'));
        }

        if (! $this->needsLogin($route) || $route->named(...self::ALLOWED)) {
            return $next($request);
        }

        $moved = self::MOVED[(string) $route->getName()] ?? null;

        if ($moved !== null && $request->isMethodSafe()) {
            return to_route($moved);
        }

        // Not found instead of forbidden, so that nobody can try out which
        // records exist.
        abort(404);
    }

    private function needsLogin(Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if ($middleware === EnsureCompanyOwner::class
                || (is_string($middleware) && ($middleware === 'auth' || Str::startsWith($middleware, ['auth:', 'auth.'])))) {
                return true;
            }
        }

        return false;
    }
}
