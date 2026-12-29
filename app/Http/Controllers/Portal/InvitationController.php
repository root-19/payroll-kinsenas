<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\AcceptInvitationRequest;
use App\Models\User;
use App\Support\Portal\PortalAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where an invited employee chooses an email and password. Open to guests: the
 * token in the link is the permission.
 */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = PortalAccess::find($token);
        $response = Inertia::render('auth/portal-invite', [
            'invitation' => $invitation === null ? null : [
                'token' => $token,
                'company' => $invitation->company->name,
                'name' => $invitation->employee?->first_name,
                'email' => $invitation->employee?->email,
            ],
            'signedInAs' => $request->user()?->email,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ])->toResponse($request);

        // Used, cancelled, expired and made-up links all look the same.
        $response->setStatusCode($invitation === null ? 404 : 200);
        $response->headers->add(['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store, private']);

        return $response;
    }

    public function store(AcceptInvitationRequest $request, string $token): RedirectResponse
    {
        if ($request->user() !== null || PortalAccess::find($token) === null) {
            return to_route('portal.invite.show', $token);
        }

        $email = $request->string('email')->toString();
        $isTaken = User::query()->where('email', $email)->exists();
        $user = null;

        try {
            $user = $isTaken ? null : PortalAccess::accept($token, $email, $request->string('password')->toString());
        } catch (UniqueConstraintViolationException) {
            $isTaken = true;
        }

        // Says nothing about whose account it is or where.
        if ($isTaken) {
            throw ValidationException::withMessages(['email' => __('This email cannot be used here. Enter another one.')]);
        }

        if ($user === null) {
            return to_route('portal.invite.show', $token);
        }

        Auth::login($user);
        $request->session()->regenerate();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your account is ready.')]);

        return to_route('portal.dashboard');
    }
}
