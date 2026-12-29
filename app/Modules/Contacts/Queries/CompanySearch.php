<?php

namespace App\Modules\Contacts\Queries;

use App\Models\User;
use App\Modules\Contacts\ContactsModule;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Platform\Contracts\SearchProvider;
use App\Modules\Platform\Data\SearchResult;
use App\Modules\Platform\Queries\CustomFieldQuery;
use App\Modules\Platform\Queries\FullTextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Finds companies (DES-0026) by name, the start of their business number, a
 * searchable custom text field, and the start of the identifier of something
 * they own, such as a registration.
 */
class CompanySearch implements SearchProvider
{
    public function __construct(
        private readonly FullTextSearch $text,
        private readonly CustomFieldQuery $customFields,
    ) {}

    public function key(): string
    {
        return Company::ALIAS;
    }

    public function label(): string
    {
        return __('Companies');
    }

    public function module(): string
    {
        return ContactsModule::key();
    }

    public function permission(): string
    {
        return Company::VIEW_PERMISSION;
    }

    public function constrain(Builder $query, string $term): void
    {
        $this->text->whereFoundBy($query, $this->probes($term));
    }

    public function results(User $user, string $term, int $limit): array
    {
        $query = Company::query()->visibleTo($user, Company::VIEW_PERMISSION);
        $this->constrain($query, $term);
        $companies = $query->orderBy('companies.name')->orderBy('companies.id')->limit($limit)->get(['id', 'name', 'locality']);
        $found = $this->foundAssets(array_values($companies->modelKeys()), $term);
        $results = [];

        foreach ($companies as $company) {
            $results[] = new SearchResult($company->id, $company->name, $found[$company->id] ?? $company->locality, route('companies.show', $company, absolute: false));
        }

        return $results;
    }

    /**
     * @return non-empty-list<QueryBuilder>
     */
    private function probes(string $term): array
    {
        $term = FullTextSearch::clean($term);
        $ids = fn (): QueryBuilder => Company::query()->toBase()->select('companies.id as id');
        $probes = [$this->text->words($ids(), 'companies.name', $term)];

        if ($term !== '') {
            $probes[] = $this->text->prefix($ids(), 'companies.business_number', $term);
            $probes[] = $this->assetsStartingWith($term)->select('company_assets.company_id as id');
        }

        $fields = $this->customFields->searchableIds(Company::ALIAS, $term);

        return $fields === null ? $probes : [...$probes, $fields];
    }

    /**
     * What made a company match, by company.
     *
     * @param  list<int|string>  $companyIds
     * @return array<int, string>
     */
    private function foundAssets(array $companyIds, string $term): array
    {
        $term = FullTextSearch::clean($term);

        if ($companyIds === [] || $term === '') {
            return [];
        }

        $found = [];

        foreach ($this->assetsStartingWith($term)->whereIn('company_id', $companyIds)->orderByDesc('identifier')->get(['company_id', 'identifier', 'name']) as $asset) {
            $found[(int) $asset->company_id] = implode(', ', array_filter([$asset->identifier, $asset->name]));
        }

        return $found;
    }

    private function assetsStartingWith(string $term): QueryBuilder
    {
        return $this->text->prefix(CompanyAsset::query()->toBase(), 'company_assets.identifier', $term);
    }
}
