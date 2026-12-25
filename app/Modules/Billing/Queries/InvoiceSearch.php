<?php

namespace App\Modules\Billing\Queries;

use App\Models\User;
use App\Modules\Billing\BillingModule;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Queries\ContactSearch;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\SearchProvider;
use App\Modules\Platform\Data\SearchResult;
use App\Modules\Platform\Queries\FullTextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Finds invoices by the start of the number, the words of the deal's title
 * and the contact.
 */
class InvoiceSearch implements SearchProvider
{
    public function __construct(
        private readonly FullTextSearch $text,
        private readonly ContactSearch $contacts,
    ) {}

    public function key(): string
    {
        return Invoice::ALIAS;
    }

    public function label(): string
    {
        return __('Invoices');
    }

    public function module(): string
    {
        return BillingModule::key();
    }

    public function permission(): string
    {
        return Invoice::VIEW_PERMISSION;
    }

    public function constrain(Builder $query, string $term): void
    {
        $this->text->whereFoundBy($query, $this->probes($term));
    }

    public function results(User $user, string $term, int $limit): array
    {
        $query = Invoice::query()->visibleTo($user, Invoice::VIEW_PERMISSION)->where('invoices.status', '!=', InvoiceStatus::Discarded);
        $this->constrain($query, $term);

        return array_values($query
            ->with(['contact:id,display_name'])
            ->orderByDesc('invoices.id')
            ->limit($limit)
            ->get(['id', 'number', 'contact_id'])
            ->map(fn (Invoice $invoice): SearchResult => new SearchResult($invoice->id, $invoice->number ?? __('Invoice draft'), $invoice->contact->display_name, route('invoices.show', $invoice, absolute: false)))
            ->all());
    }

    /**
     * @return non-empty-list<QueryBuilder>
     */
    private function probes(string $term): array
    {
        $term = FullTextSearch::clean($term);
        $deals = $this->text->words(Deal::query()->toBase()->select('deals.id as id'), 'deals.title', $term);
        $probes = [
            $this->ids()->whereIn('invoices.deal_id', $this->text->foundIds([$deals])),
            $this->ids()->whereIn('invoices.contact_id', $this->text->foundIds($this->contacts->probes($term))),
        ];

        return $term === '' ? $probes : [...$probes, $this->text->prefix($this->ids(), 'invoices.number', $term)];
    }

    private function ids(): QueryBuilder
    {
        return Invoice::query()->toBase()->select('invoices.id as id');
    }
}
