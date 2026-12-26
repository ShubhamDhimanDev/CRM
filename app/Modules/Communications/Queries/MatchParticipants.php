<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Data\EmailAddress;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Expression;

/**
 * The contacts an email is with (DES-0012 "Which contact and which deal").
 * The mailbox itself and the users of the CRM are left out, so an email among
 * colleagues is with nobody, even when one of them is a contact too.
 */
class MatchParticipants
{
    /**
     * Addresses looked at of one email; a longer list is a mailing.
     */
    private const int MAX_ADDRESSES = 200;

    public function __construct(private readonly TimelineTargetRegistry $targets) {}

    /**
     * @param  list<EmailAddress>  $participants
     * @return list<Contact> In the order of the participants
     */
    public function handle(Mailbox $mailbox, array $participants): array
    {
        $addresses = array_values(array_unique(array_filter(
            array_map(fn (EmailAddress $participant): string => $participant->normalized(), $participants),
            fn (string $address): bool => $address !== '' && $address !== $mailbox->address,
        )));
        $addresses = array_slice($addresses, 0, self::MAX_ADDRESSES);
        $addresses = array_values(array_diff($addresses, $this->colleagues($addresses)));

        if ($addresses === []) {
            return [];
        }

        $found = Contact::query()
            ->whereIn('email_normalized', $addresses)
            ->whereNull('merged_into_id')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('email_normalized');
        $contacts = [];

        foreach ($addresses as $address) {
            $sharing = $found->get($address);

            if ($sharing !== null) {
                $contacts[] = $this->choose($sharing);
            }
        }

        return array_values(array_filter($contacts));
    }

    /**
     * Whether the address is one of a colleague.
     */
    public function isColleague(?EmailAddress $address): bool
    {
        return $address !== null && $this->colleagues([$address->normalized()]) !== [];
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    private function colleagues(array $addresses): array
    {
        if ($addresses === []) {
            return [];
        }

        return [
            ...User::query()->whereIn(new Expression('lower(email)'), $addresses)->get(['id', 'email'])->map(fn (User $user): string => mb_strtolower($user->email))->all(),
            ...Mailbox::query()->whereIn('address', $addresses)->get(['id', 'address'])->map(fn (Mailbox $mailbox): string => $mailbox->address)->all(),
        ];
    }

    /**
     * Of several contacts with one address the one with an open deal, then
     * the one changed last.
     *
     * @param  Collection<int, Contact>  $sharing  The one changed last first
     */
    private function choose(Collection $sharing): ?Contact
    {
        if ($sharing->count() > 1) {
            foreach ($sharing as $contact) {
                if ($this->targets->openRecordsOf([$contact->id]) !== []) {
                    return $contact;
                }
            }
        }

        return $sharing->first();
    }
}
