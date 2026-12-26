<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Actions\DisconnectMailbox;
use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Communications\Queries\MailboxOf;
use App\Modules\Communications\Queries\MailboxProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page a user connects their own mailbox on (DES-0012 "Connecting"). The
 * sign-in itself runs at the adapter's address.
 */
class MailboxController extends Controller
{
    public function __construct(
        private readonly MailboxOf $mailboxOf,
        private readonly MailboxProviders $providers,
    ) {}

    public function show(Request $request): Response
    {
        $user = $this->actor($request);
        $mailbox = $this->mailboxOf->user($user->id);
        $last = $mailbox ?? Mailbox::query()->where('user_id', $user->id)->latest('updated_at')->first();

        return Inertia::render('settings/mailbox', [
            'mailbox' => $mailbox === null ? null : [
                'address' => $mailbox->address,
                'provider' => $this->providers->named($mailbox->provider)?->label() ?? $mailbox->provider,
                'isWorking' => $this->providers->working($mailbox) !== null,
                'connectedAt' => $mailbox->connected_at->toIso8601String(),
                'syncedAt' => $mailbox->synced_at?->toIso8601String(),
            ],
            'lastAddress' => $last?->address,
            'providers' => array_map(fn (MailboxProvider $provider): array => [
                'key' => $provider->key(),
                'label' => $provider->label(),
                'connectUrl' => $provider->connectUrl(),
            ], $this->providers->available()),
        ]);
    }

    public function destroy(Request $request, DisconnectMailbox $disconnectMailbox): RedirectResponse
    {
        $user = $this->actor($request);
        $mailbox = $this->mailboxOf->user($user->id);

        if ($mailbox !== null) {
            $this->providers->named($mailbox->provider)?->disconnect($user, $user->id);
            $disconnectMailbox->handle($mailbox, $user);

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Your mailbox is disconnected.')]);
        }

        return to_route('communications.mailbox.show');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
