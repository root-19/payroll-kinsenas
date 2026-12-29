<?php

namespace App\Http\Middleware;

use App\Enums\LeaveStatus;
use App\Models\User;
use App\Support\Portal\PortalPhoto;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                // Without the company or employee record, if one was loaded.
                'user' => $user?->withoutRelations(),
            ],
            'company' => fn () => $user?->company?->only(['name']),
            'portalUser' => fn () => $user?->isEmployee() === true ? $this->portalUser($user) : null,
            'pendingLeave' => fn () => $this->pendingLeave($request),
            'trial' => $user?->trialSummary(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Get the name and photo for the employee portal. Set for employee logins
     * only, so pages can also use it to tell them apart.
     *
     * @return array{name: string, photo_url: string|null}
     */
    private function portalUser(User $user): array
    {
        return [
            'name' => $user->employee?->fullName() ?? $user->name,
            'photo_url' => $user->employee === null ? null : PortalPhoto::url($user->employee),
        ];
    }

    /**
     * Count the leave requests waiting for approval, for the sidebar.
     */
    private function pendingLeave(Request $request): int
    {
        if ($request->user()?->isEmployee() === true) {
            return 0;
        }

        try {
            return $request->user()?->company?->leaveRequests()->where('status', LeaveStatus::Pending)->count() ?? 0;
        } catch (QueryException) {
            // The table is missing until the latest migration has been run.
            return 0;
        }
    }
}
