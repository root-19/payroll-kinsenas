<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\Portal\PortalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The owner's side of the employee portal, on the employee profile.
 */
class PortalAccessController extends Controller
{
    use ShowsToasts;

    /**
     * Make a link, also to replace an earlier one. The page shows it once.
     */
    public function invite(Request $request, Employee $employee): RedirectResponse
    {
        $this->ensureReady();
        $link = PortalAccess::invite($employee, $request->user());

        if ($link === null) {
            return $this->backWithToast(__('This employee left or already has a login.'), 'error');
        }

        Inertia::flash('portalLink', $link);

        if (! $request->boolean('email')) {
            return back();
        }

        return PortalAccess::send($employee, $link)
            ? $this->backWithToast(__('Invitation sent to :email.', ['email' => $employee->email]))
            : $this->backWithToast(__('The email could not be sent. Copy the link instead.'), 'error');
    }

    public function revoke(Employee $employee): RedirectResponse
    {
        $this->ensureReady();
        PortalAccess::revoke($employee);

        return $this->backWithToast(__('Invitation cancelled. The link no longer works.'));
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->ensureReady();
        $request->validate(['enabled' => ['required', 'boolean']]);
        $isEnabled = $request->boolean('enabled');
        PortalAccess::setEnabled($employee, $isEnabled);

        return $this->backWithToast($isEnabled ? __('Portal access turned on.') : __('Portal access turned off.'));
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        $this->ensureReady();
        PortalAccess::removeLogin($employee);

        return $this->backWithToast(__('Login removed. You can invite this employee again.'));
    }

    /**
     * There is no portal until the latest migration has been run.
     */
    private function ensureReady(): void
    {
        abort_unless(PortalAccess::isReady(), 404);
    }
}
