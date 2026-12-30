<?php

namespace App\Modules\Quotes\Queries;

use App\Modules\Catalogue\Queries\DocumentFormatter;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\CursorPage;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Database\Eloquent\Builder;

/**
 * The quotes a customer sees in the portal (DES-0031): those their link opens,
 * so no drafts and none that were replaced or withdrawn. Name every key here,
 * so that nothing internal slips in.
 *
 * @phpstan-type CustomerQuoteRow array{id: int, number: string, title: string|null, date: string|null, validUntil: string|null, total: string, state: string}
 */
class QuotesOfCustomer
{
    private const int PER_PAGE = 20;

    private const int OPEN_MAX = 10;

    public function __construct(
        private readonly QuoteStates $states,
        private readonly DocumentFormatter $formatter,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * Those that wait for an answer, the first to run out first.
     *
     * @param  non-empty-list<int>  $contactIds
     * @return list<CustomerQuoteRow>
     */
    public function open(array $contactIds): array
    {
        $quotes = $this->visible($contactIds)
            ->where('status', QuoteStatus::Sent)
            ->where(fn (Builder $valid): Builder => $valid->whereNull('valid_until')->orWhere('valid_until', '>=', $this->states->today()))
            ->orderBy('valid_until')->orderBy('id')->limit(self::OPEN_MAX)->get();

        return array_values($quotes->map(fn (Quote $quote): array => $this->row($quote))->all());
    }

    /**
     * All of them, newest first.
     *
     * @param  non-empty-list<int>  $contactIds
     * @return array{data: list<CustomerQuoteRow>, prev_page_url: string|null, next_page_url: string|null}
     */
    public function page(array $contactIds): array
    {
        return CursorPage::of($this->visible($contactIds)->orderByDesc('id')->cursorPaginate(self::PER_PAGE), fn (Quote $quote): array => $this->row($quote));
    }

    /**
     * @param  non-empty-list<int>  $contactIds
     */
    public function find(array $contactIds, int $id): ?Quote
    {
        return $this->visible($contactIds)->find($id);
    }

    /**
     * @param  non-empty-list<int>  $contactIds
     * @return Builder<Quote>
     */
    private function visible(array $contactIds): Builder
    {
        return Quote::query()->whereIn('contact_id', $contactIds)->whereIn('status', [QuoteStatus::Sent, QuoteStatus::Accepted]);
    }

    /**
     * @return CustomerQuoteRow
     */
    private function row(Quote $quote): array
    {
        return [
            'id' => $quote->id,
            'number' => $quote->number,
            'title' => $quote->title,
            'date' => $this->formatter->day($quote->issue_date),
            'validUntil' => $this->formatter->day($quote->valid_until),
            'total' => $this->money->format($quote->total),
            'state' => $this->states->of($quote)->value,
        ];
    }
}
