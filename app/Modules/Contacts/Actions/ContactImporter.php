<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactImportExtension;
use App\Modules\Contacts\Contracts\ContactImportExtensions;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactImportFields;
use App\Modules\Contacts\Queries\ContactMatches;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportOption;
use App\Modules\Platform\Data\Imports\ImportRow;
use App\Modules\Platform\Data\Imports\ImportRowResult;
use App\Modules\Platform\Queries\ImportCustomFields;
use App\Modules\Platform\Queries\OwnerChoices;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Imports contacts from a CSV file (DES-0007 "Importers", #14). A contact
 * with the same email, else the same phone number, only gains the details it
 * has none of, so an import never overwrites what staff entered; with
 * "update existing contacts" off its row is rejected.
 */
class ContactImporter implements Importer
{
    public const string PERMISSION = 'contacts.contact.import';

    public function __construct(
        private readonly ContactImportFields $contactFields,
        private readonly ImportCustomFields $customFields,
        private readonly OwnerChoices $owners,
        private readonly ContactAttributes $attributes,
        private readonly ContactMatches $matches,
        private readonly FindOrCreateContact $findOrCreateContact,
        private readonly ContactImportExtensions $extensions,
    ) {}

    public function key(): string
    {
        return 'contacts.contacts';
    }

    public function label(): string
    {
        return __('Contacts');
    }

    public function module(): string
    {
        return 'contacts';
    }

    public function permission(): string
    {
        return self::PERMISSION;
    }

    public function recordType(): string
    {
        return Contact::ALIAS;
    }

    public function fields(User $user): array
    {
        return [
            ...$this->contactFields->fields(),
            new ImportField('tags', __('Tags'), __('Contact'), takesSeveral: true),
            ...array_merge(...array_map(fn (ContactImportExtension $extension): array => $extension->fields(), $this->extensions->all())),
            ...$this->customFields->fields(Contact::ALIAS, __('Custom fields')),
        ];
    }

    public function identifyingFields(): array
    {
        return ContactImportFields::IDENTIFYING;
    }

    public function options(): array
    {
        return [
            new ImportOption(
                key: 'owner_id',
                label: __('Owner of new contacts'),
                choices: $this->owners->handle(),
                emptyLabel: __('Nobody'),
            ),
            new ImportOption(
                key: 'update_existing',
                label: __('Update existing contacts'),
                default: true,
                help: __('Fills in details an existing contact does not have yet. Details it has are never changed. When off, rows of existing contacts are rejected.'),
            ),
        ];
    }

    public function import(ImportRow $row): ImportRowResult
    {
        $data = $this->contactFields->contact($row);
        $details = $this->attributes->validated($data);
        $isExisting = $this->matches->byEmail($details['email']) !== null || $this->matches->byPhone($details['phone'], $details['country_code']) !== null;

        if ($isExisting && ! $row->isOn('update_existing')) {
            throw ValidationException::withMessages(['contact' => __('A contact with this email or phone number already exists.')]);
        }

        $ownerId = $row->id('owner_id');

        return DB::transaction(function () use ($row, $data, $ownerId): ImportRowResult {
            $contact = $this->findOrCreateContact->handle(null, $data, $ownerId === null ? null : User::query()->findOrFail($ownerId));
            $isNew = $contact->wasRecentlyCreated;
            $values = $this->customFields->values(Contact::ALIAS, $row);

            if (! $isNew) {
                $blank = array_filter($contact->customFields(), fn (mixed $value): bool => $value === null || $value === '' || $value === []);
                $values = array_intersect_key($values, $blank);
            }

            $contact->saveCustomFields($values, $row->user, requiresAll: $isNew);
            $tags = ($names = $row->items('tags')) === [] ? [] : $contact->attachTags($names, $row->user)['added'];
            $hasMore = array_filter(array_map(fn (ContactImportExtension $extension): bool => $extension->import($contact, $row), $this->extensions->all())) !== [];

            return match (true) {
                $isNew => ImportRowResult::created(),
                $contact->wasChanged() || $values !== [] || $tags !== [] || $hasMore => ImportRowResult::updated(),
                default => ImportRowResult::updated(__('Nothing to add: the contact already had these details.')),
            };
        });
    }
}
