<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactList;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Data\Lists\ActiveFilter;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Who a campaign goes to (DES-0033): the contacts the filters of the contacts
 * list find among those the user may see, less everybody without an email
 * address (or a phone number, for an SMS) and everybody who did not agree to
 * marketing messages of this kind or unsubscribed. Nor to an address that emails
 * came back from (DES-0039).
 */
class CampaignAudience
{
    public function __construct(
        private readonly ListRegistry $lists,
        private readonly ListQuery $listQuery,
        private readonly MarketingConsent $consent,
        private readonly BouncedAddresses $bounced,
    ) {}

    /**
     * @param  array<array-key, mixed>  $filters
     *
     * @throws ValidationException keyed `filters.<index>.<part>` for a filter that is gone or has no such value, so a campaign never goes to more people than chosen
     */
    public function resolve(User $user, array $filters): ListState
    {
        return $this->listQuery->resolve($this->lists->schemaFor(ContactList::KEY, $user), [
            'filters' => $filters,
            'sort' => '',
            'columns' => 'display_name',
        ])->state;
    }

    /**
     * The filters as they are stored.
     *
     * @return list<array{filter: string, operator: string, value?: string|list<string>}>
     */
    public function stored(ListState $state): array
    {
        return array_map(fn (ActiveFilter $filter): array => $filter->toArray(), $state->filters);
    }

    /**
     * How many get the message, and why the others do not.
     *
     * @return array{matching: int, recipients: int, withoutAddress: int, withoutConsent: int, bounced: int, sameAddress: int}
     */
    public function counts(User $user, ListState $state, ChannelType $channel = ChannelType::Email): array
    {
        $address = 'contacts.'.MarketingConsent::contactColumnFor($channel);
        $matching = $this->contacts($user, $state)->count();
        $withoutAddress = $this->contacts($user, $state)->whereNull($address)->count();
        $agreed = $this->agreed($user, $state, $channel)->count();
        $reachable = $this->recipients($user, $state, $channel)->count();
        $recipients = $this->recipients($user, $state, $channel)->distinct()->count($address);

        return [
            'matching' => $matching,
            'recipients' => $recipients,
            'withoutAddress' => $withoutAddress,
            'withoutConsent' => $matching - $withoutAddress - $agreed,
            'bounced' => $agreed - $reachable,
            'sameAddress' => $reachable - $recipients,
        ];
    }

    /**
     * Several contacts can have the same address; `SendDueCampaigns` writes to
     * it once.
     *
     * @return Builder<Contact>
     */
    public function recipients(User $user, ListState $state, ChannelType $channel = ChannelType::Email): Builder
    {
        $agreed = $this->agreed($user, $state, $channel);

        return $channel === ChannelType::Email ? $this->bounced->constrain($agreed, hasBounced: false) : $agreed;
    }

    /**
     * @return Builder<Contact>
     */
    private function agreed(User $user, ListState $state, ChannelType $channel): Builder
    {
        return $this->consent->constrain($this->contacts($user, $state)->whereNotNull('contacts.'.MarketingConsent::contactColumnFor($channel)), channel: $channel);
    }

    /**
     * The filters a user can choose from, with the names of the values the
     * state uses.
     *
     * @return list<array<string, mixed>>
     */
    public function filters(User $user, ListState $state): array
    {
        return $this->lists->schemaFor(ContactList::KEY, $user)->toArray($state)['filters'];
    }

    /**
     * @return Builder<Contact>
     */
    private function contacts(User $user, ListState $state): Builder
    {
        /** @var Builder<Contact> $query The model of the contacts list */
        $query = $this->listQuery->query($this->lists->schemaFor(ContactList::KEY, $user), $state, $user);

        return $query->reorder();
    }
}
