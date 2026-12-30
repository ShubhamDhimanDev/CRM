<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Actions\RecordMarketingConsent;
use App\Modules\Communications\Actions\WithdrawMarketingConsent;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\ConsentSource;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The consents of a contact to marketing emails and SMS, noted by a user who was told
 * so (DES-0033).
 */
class MarketingConsentController extends Controller
{
    /**
     * @throws ValidationException keyed `wording`
     */
    public function store(Request $request, Contact $contact, RecordMarketingConsent $recordConsent, MarketingConsent $consent): RedirectResponse
    {
        Gate::authorize('update', $contact);
        $channel = $request->enum('channel', ChannelType::class) ?? ChannelType::Email;
        $request->validate(['wording' => ['required', 'string', 'max:'.ConsentRecord::WORDING_MAX]], ['wording.required' => __('Enter how the customer agreed.')]);

        if ($contact->getAttribute(MarketingConsent::contactColumnFor($channel)) === null) {
            throw ValidationException::withMessages(['wording' => $channel === ChannelType::Email ? __('First add an email address to the contact.') : __('First add a phone number to the contact.')]);
        }

        if (! $consent->allows($contact)) {
            throw ValidationException::withMessages(['wording' => __('This customer unsubscribed. Switch the follow-up messages on first, if they asked for it.')]);
        }

        $recordConsent->handle($contact, ConsentSource::Staff, $request->string('wording')->toString(), $this->actor($request), channel: $channel);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($channel === ChannelType::Email ? ':contact can get marketing emails.' : ':contact can get marketing SMS.', ['contact' => $contact->display_name])]);

        return to_route('contacts.show', $contact);
    }

    public function destroy(Request $request, Contact $contact, WithdrawMarketingConsent $withdrawConsent): RedirectResponse
    {
        Gate::authorize('update', $contact);
        $channel = $request->enum('channel', ChannelType::class) ?? ChannelType::Email;
        $withdrawConsent->handle($this->actor($request), $contact, $channel);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($channel === ChannelType::Email ? ':contact gets no marketing emails.' : ':contact gets no marketing SMS.', ['contact' => $contact->display_name])]);

        return to_route('contacts.show', $contact);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
