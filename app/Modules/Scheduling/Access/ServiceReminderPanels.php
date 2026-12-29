<?php

namespace App\Modules\Scheduling\Access;

use App\Models\User;
use App\Modules\Contacts\Data\CompanyPanel;
use App\Modules\Contacts\Data\ContactPanel;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\CompanyAssets;
use App\Modules\Scheduling\Models\ServiceReminder;
use App\Modules\Scheduling\Queries\ServiceReminderRows;
use App\Modules\Scheduling\SchedulingModule;

/**
 * The next services on the page of a contact and of a company (DES-0028).
 */
class ServiceReminderPanels
{
    private const string COMPONENT = 'scheduling/service-reminders';

    public function __construct(
        private readonly ServiceReminderRows $rows,
        private readonly CompanyAssets $assets,
    ) {}

    public function forContacts(): ContactPanel
    {
        return new ContactPanel(
            key: 'scheduling.service_reminders',
            label: __('Service reminders'),
            module: SchedulingModule::key(),
            component: self::COMPONENT,
            props: $this->contactProps(...),
            order: 60,
            permission: Contact::VIEW_PERMISSION,
        );
    }

    public function forCompanies(): CompanyPanel
    {
        return new CompanyPanel(
            key: 'scheduling.service_reminders',
            label: __('Service reminders'),
            module: SchedulingModule::key(),
            component: self::COMPONENT,
            props: $this->companyProps(...),
            order: 30,
            permission: Contact::VIEW_PERMISSION,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function contactProps(Contact $contact, User $user): ?array
    {
        if ($contact->trashed() || $contact->isErased()) {
            return null;
        }

        $rows = $this->rows->open(ServiceReminder::query()->where('contact_id', $contact->id), $user);
        $canAdd = $user->can('update', $contact);

        return $rows === [] && ! $canAdd ? null : [
            'contactId' => $contact->id,
            'reminders' => $rows,
            'assetLabels' => $this->assets->labels()->toArray(),
            'choices' => $canAdd ? $this->choices($contact) : [],
            'canAdd' => $canAdd,
        ];
    }

    /**
     * Those of what the company owns, as far as the user sees the contact.
     *
     * @return array<string, mixed>|null
     */
    public function companyProps(Company $company, User $user): ?array
    {
        $rows = $this->rows->open(ServiceReminder::query()->whereIn('company_asset_id', $company->assets()->select('id')), $user);

        return $rows === [] ? null : [
            'contactId' => null,
            'reminders' => $rows,
            'assetLabels' => $this->assets->labels()->toArray(),
            'choices' => [],
            'canAdd' => false,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function choices(Contact $contact): array
    {
        $assets = Company::ofContact($contact->id)?->assets()->whereNull('archived_at')->orderBy('identifier')->get() ?? collect();

        return array_values($assets->map(fn (CompanyAsset $asset): array => [
            'value' => (string) $asset->id,
            'label' => implode(', ', array_filter([$asset->identifier, $asset->name])),
        ])->all());
    }
}
