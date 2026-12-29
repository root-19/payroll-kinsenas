<?php

namespace App\Http\Middleware;

use App\Support\SetupProgress;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Company setup needs a company, and only its owner may change it.
 */
class EnsureCompanyOwner
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $company = $user?->company;

        if ($company === null) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => __('Save your company profile first. The other setup pages open after that.'),
            ]);

            return to_route('company.profile.edit');
        }

        abort_unless($company->isOwnedBy($user), 403);

        Inertia::share('setupNext', fn () => SetupProgress::next($company, $request->route()?->getName()));

        return $next($request);
    }
}
