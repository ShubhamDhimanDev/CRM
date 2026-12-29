<?php

namespace App\Modules\Contacts\Queries;

use App\Models\User;
use App\Modules\Contacts\ContactsModule;
use App\Modules\Contacts\Contracts\PhoneNormalizer;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\SearchProvider;
use App\Modules\Platform\Data\SearchResult;
use App\Modules\Platform\Queries\CustomFieldQuery;
use App\Modules\Platform\Queries\FullTextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Finds contacts (DES-0007 "Quick search") by name, the start of an email
 * or phone number, the name of their company, and the start of a searchable
 * custom text field.
 */
class ContactSearch implements SearchProvider
{
    public function __construct(
        private readonly FullTextSearch $text,
        private readonly PhoneNormalizer $phones,
        private readonly CustomFieldQuery $customFields,
    ) {}

    public function key(): string
    {
        return Contact::ALIAS;
    }

    public function label(): string
    {
        return __('Contacts');
    }

    public function module(): string
    {
        return ContactsModule::key();
    }

    public function permission(): string
    {
        return Contact::VIEW_PERMISSION;
    }

    public function constrain(Builder $query, string $term): void
    {
        $this->text->whereFoundBy($query, $this->probes($term));
    }

    public function results(User $user, string $term, int $limit): array
    {
        $query = Contact::query()->visibleTo($user, Contact::VIEW_PERMISSION);
        $this->constrain($query, $term);
        $results = [];

        foreach ($query->orderByDesc('contacts.id')->limit($limit)->get(['id', 'display_name', 'email', 'phone']) as $contact) {
            // The name is the email or phone number when a contact has no name.
            $details = array_diff(array_filter([$contact->email, $contact->phone]), [$contact->display_name]);
            $results[] = new SearchResult($contact->id, $contact->display_name, array_first($details), route('contacts.show', $contact, absolute: false));
        }

        return $results;
    }

    /**
     * The ids the term finds, before visibility. Deals use them to find a
     * deal by its contact.
     *
     * @return non-empty-list<QueryBuilder>
     */
    public function probes(string $term): array
    {
        $term = FullTextSearch::clean($term);
        $probes = [$this->text->words($this->ids(), 'contacts.display_name', $term)];

        $companies = $this->text->words(Company::query()->toBase()->select('companies.id as id'), 'companies.name', $term);
        $probes[] = $this->ids()->whereIn('contacts.company_id', $this->text->foundIds([$companies]));

        if ($term !== '' && ! str_contains($term, ' ')) {
            $probes[] = $this->text->prefix($this->ids(), 'contacts.email_normalized', mb_strtolower($term));
        }

        foreach ($this->phones->prefixes($term) as $prefix) {
            $probes[] = $this->text->prefix($this->ids(), 'contacts.phone_e164', $prefix);
        }

        $fields = $this->customFields->searchableIds(Contact::ALIAS, $term);

        return $fields === null ? $probes : [...$probes, $fields];
    }

    private function ids(): QueryBuilder
    {
        return Contact::query()->toBase()->select('contacts.id as id');
    }
}
