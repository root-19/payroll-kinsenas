<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\BankReceipt;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/profile');
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user()->fill($request->validated());
        $oldName = $user->getOriginal('name');
        $changes = array_values(array_filter([
            $user->isDirty('name') ? ['label' => 'Name', 'old' => $oldName, 'new' => $user->name] : null,
            $user->isDirty('email') ? ['label' => 'Email'] : null,
        ]));

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        DB::transaction(function () use ($user, $changes): void {
            $user->save();

            if ($changes !== []) {
                Audit::record(AuditModule::Account, AuditAction::Changed, 'Changed their account details.', changes: $changes);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();
        $company = $user->company;

        Auth::logout();

        DB::transaction(function () use ($user): void {
            Audit::record(AuditModule::Account, AuditAction::Deleted, 'Deleted their account.', user: $user);
            $user->delete();
        });

        // Nobody can run the company once its last user is gone. The logins of
        // its employees are deleted with it.
        if ($company !== null && $company->users()->get()->every(fn (User $other) => $other->isEmployee())) {
            $receipts = BankReceipt::pathsOf($company);
            $company->delete();
            // The rows went with the company; their pictures are files.
            Storage::disk(BankReceipt::DISK)->delete($receipts);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
