<?php

namespace App\Modules\Contacts\Queries;

use App\Models\User;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;

/**
 * A company with everything of Contacts its page shows (DES-0026). The caller
 * authorises viewing it.
 */
class CompanyDetails
{
    public const int CONTACTS_LIMIT = 50;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Company $company): array
    {
        $company->load(['owner:id,name', 'team:id,name', 'tags']);

        return [
            'id' => $company->id,
            'name' => $company->name,
            'businessNumber' => $company->business_number,
            'email' => $company->email,
            'phone' => $company->phone,
            'addressLine1' => $company->address_line1,
            'addressLine2' => $company->address_line2,
            'locality' => $company->locality,
            'region' => $company->region,
            'postcode' => $company->postcode,
            'countryCode' => $company->country_code,
            'owner' => $company->owner === null ? null : ['id' => $company->owner->id, 'name' => $company->owner->name],
            'team' => $company->team === null ? null : ['id' => $company->team->id, 'name' => $company->team->name],
            'terms' => [
                'paymentDueDays' => $company->payment_due_days,
                'defaultDueDays' => $this->settings->get(PaymentTermsSettings::class)->due_days,
                'creditLimit' => $company->credit_limit?->storageValue(),
                'isOnHold' => $company->is_on_hold,
                'holdReason' => $company->hold_reason,
            ],
            'createdAt' => $company->created_at?->toIso8601String(),
            'customFields' => $company->customFields(),
            'tags' => $company->tags->map(fn ($tag): array => ['id' => $tag->id, 'name' => $tag->name, 'colour' => $tag->colour])->values()->all(),
        ];
    }

    /**
     * The people of the company the user can see, by name.
     *
     * @return array{rows: list<array{id: int, displayName: string, email: string|null, phone: string|null, canUpdate: bool}>, total: int}
     */
    public function contacts(Company $company, User $user): array
    {
        $query = $company->contacts()->visibleTo($user, Contact::VIEW_PERMISSION);

        return [
            'total' => (clone $query)->count(),
            'rows' => array_values($query->orderBy('display_name')->orderBy('id')->limit(self::CONTACTS_LIMIT)->get()->map(fn (Contact $contact): array => [
                'id' => $contact->id,
                'displayName' => $contact->display_name,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'canUpdate' => $user->can('update', $contact),
            ])->all()),
        ];
    }
}
