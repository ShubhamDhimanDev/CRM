<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\InviteUser;
use App\Modules\Platform\Actions\ResendInvitation;
use App\Modules\Platform\Actions\RevokeInvitation;
use App\Modules\Platform\Http\Requests\Admin\InviteUserRequest;
use App\Modules\Platform\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Sends, resends and revokes invitations (DES-0003 "Users and
 * invitations") for the users admin (TASK-0024). The routes authorise
 * `platform.user.invite`; the Actions apply the delegation limits (D6) on
 * fresh data. Each returns to the previous page with a toast, or with the
 * errors under the field.
 */
class InvitationController extends Controller
{
    public function store(InviteUserRequest $request, InviteUser $inviteUser): RedirectResponse
    {
        $invitation = $inviteUser->handle($this->actor($request), $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent to :email.', ['email' => $invitation->email])]);

        return back();
    }

    public function resend(Request $request, Invitation $invitation, ResendInvitation $resendInvitation): RedirectResponse
    {
        $resendInvitation->handle($this->actor($request), $invitation);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent again to :email.', ['email' => $invitation->email])]);

        return back();
    }

    public function destroy(Request $request, Invitation $invitation, RevokeInvitation $revokeInvitation): RedirectResponse
    {
        $revokeInvitation->handle($this->actor($request), $invitation);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation to :email revoked.', ['email' => $invitation->email])]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
