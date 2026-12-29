<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PortalProfileRequest;
use App\Http\Requests\Portal\SignInEmailRequest;
use App\Models\Employee;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Portal\PortalPhoto;
use App\Support\PrivateNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortalProfileController extends Controller
{
    use FindsPortalEmployee, ShowsToasts;

    public function edit(Request $request): Response
    {
        $employee = $this->employee($request)->load(['department', 'position']);
        $numbers = [];

        foreach (PrivateNumber::FIELDS as $field) {
            $numbers[$field] = PrivateNumber::mask($employee->{$field});
        }

        return Inertia::render('portal/profile', [
            'employee' => [
                ...$employee->only(['employee_number', ...PortalProfileRequest::FIELDS, 'bank_name']),
                'name' => $employee->fullName(),
                'photo_url' => PortalPhoto::url($employee),
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
                'date_hired' => $employee->date_hired->toDateString(),
                'employment_status' => $employee->employment_status->label(),
                'numbers' => $numbers,
            ],
            'loginEmail' => $request->user()->email,
        ]);
    }

    public function update(PortalProfileRequest $request): RedirectResponse
    {
        $employee = $this->employee($request);
        $old = $employee->photo_path;
        $employee->fill($request->safe()->only(PortalProfileRequest::FIELDS));

        if ($request->hasFile('photo')) {
            $employee->photo_path = $request->file('photo')->store('employee-photos', Employee::PHOTO_DISK) ?: $old;
        } elseif ($request->boolean('remove_photo')) {
            $employee->photo_path = null;
        }

        $employee->save();

        if ($old !== null && $old !== $employee->photo_path) {
            Storage::disk(Employee::PHOTO_DISK)->delete($old);
        }

        return $this->backWithToast(__('Profile saved.'));
    }

    /**
     * Change the email used to sign in. The contact email stays as it is.
     */
    public function updateEmail(SignInEmailRequest $request): RedirectResponse
    {
        $user = $request->user();
        $email = $request->string('login_email')->toString();
        $isTaken = User::query()->where('email', $email)->whereKeyNot($user->id)->exists();

        try {
            if (! $isTaken) {
                DB::transaction(function () use ($user, $email): void {
                    $user->forceFill(['email' => $email, 'email_verified_at' => null]);

                    if ($user->isDirty('email')) {
                        $user->save();
                        Audit::record(AuditModule::Portal, AuditAction::Changed, 'Changed their sign-in email.', $user->employee);
                    }
                });
            }
        } catch (UniqueConstraintViolationException) {
            $isTaken = true;
        }

        if ($isTaken) {
            throw ValidationException::withMessages(['login_email' => __('This email cannot be used here. Enter another one.')]);
        }

        return $this->backWithToast(__('Sign-in email changed.'));
    }

    public function photo(Request $request): StreamedResponse
    {
        $path = $this->employee($request)->photo_path;

        abort_if($path === null || ! Storage::disk(Employee::PHOTO_DISK)->exists($path), 404);

        return Storage::disk(Employee::PHOTO_DISK)->response($path, headers: [
            // Not kept, because another employee may sign in on this device.
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
