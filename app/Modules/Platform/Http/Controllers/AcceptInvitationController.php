<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Actions\AcceptInvitation;
use App\Modules\Platform\Http\Requests\AcceptInvitationRequest;
use App\Modules\Platform\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The invitation acceptance page (DES-0003 "Users and invitations"): a
 * guest route, rate limited by `invitations` (10 per minute per IP). The
 * page itself is TASK-0025. Accepting creates the user through
 * `AcceptInvitation` and signs them in.
 */
class AcceptInvitationController extends Controller
{
    /**
     * Shows the acceptance form. `invitation` is null when the link is
     * unknown, used, revoked or expired; the page then shows `message`.
     */
    public function show(string $token): Response
    {
        $invitation = Invitation::query()
            ->where('token_hash', Invitation::hashToken($token))
            ->first(['id', 'email', 'name', 'expires_at', 'accepted_at', 'revoked_at']);

        $acceptable = $invitation !== null && $invitation->canBeAccepted();

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'invitation' => $acceptable ? [
                'email' => $invitation->email,
                'name' => $invitation->name,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
            ] : null,
            'message' => $acceptable ? null : __('This invitation can no longer be accepted. Ask for a new one.'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Creates the user, signs them in and opens the dashboard.
     */
    public function store(AcceptInvitationRequest $request, AcceptInvitation $acceptInvitation, string $token): RedirectResponse
    {
        /** @var array{name: string, password: string} $validated */
        $validated = $request->validated();

        $user = $acceptInvitation->handle($token, trim($validated['name']), $validated['password']);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->intended(config('fortify.home'));
    }
}
