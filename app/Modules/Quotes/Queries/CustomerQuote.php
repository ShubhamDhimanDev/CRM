<?php

namespace App\Modules\Quotes\Queries;

use App\Modules\Catalogue\Queries\DocumentFormatter;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Quotes\Documents\QuoteDocument;
use App\Modules\Quotes\Enums\QuoteState;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Arr;

/**
 * A quote as its customer sees it online (DES-0009 "Public links"): what the
 * PDF prints, written the same way, and whether it can still be accepted.
 * Name every key here, so that nothing internal slips in: no costs, no ids,
 * no staff.
 */
class CustomerQuote
{
    /**
     * What the page shows of the PDF's content.
     */
    private const array DOCUMENT_KEYS = ['dates', 'intro', 'lines', 'totals', 'taxes', 'pricesIncludeTax', 'terms'];

    public function __construct(
        private readonly QuoteDocument $document,
        private readonly DocumentFormatter $formatter,
        private readonly QuoteStates $states,
        private readonly QuotePdf $quotePdf,
        private readonly Settings $settings,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Quote $quote): array
    {
        $quote->loadMissing(['deal', 'contact', 'lines']);
        $regional = $this->settings->get(RegionalSettings::class);

        return [
            'number' => $quote->number,
            'title' => $quote->title,
            'customerName' => $quote->contact->display_name,
            'state' => $this->states->of($quote)->value,
            'validUntil' => $this->formatter->day($quote->valid_until),
            'accepted' => $quote->accepted_at === null ? null : [
                'name' => (string) $quote->accepted_name,
                'at' => $quote->accepted_at->setTimezone($regional->timezone)->format($regional->date_format->phpFormat().' '.$regional->time_format->phpFormat()),
            ],
            'hasPdf' => $this->quotePdf->storedPath($quote) !== null,
            ...Arr::only($this->document->data($quote)->view, self::DOCUMENT_KEYS),
            'details' => array_map(fn (array $field): array => Arr::only($field, ['label', 'value']), $this->customFields->documentValues($quote->deal)),
        ];
    }

    /**
     * How the customer reaches the business.
     *
     * @return array{phone: string|null, email: string|null}
     */
    public function contact(): array
    {
        return $this->settings->get(BusinessSettings::class)->contact();
    }

    /**
     * Why the link no longer opens the quote, or null when that is not the
     * quote's doing.
     */
    public function closedReason(Quote $quote): ?string
    {
        $number = ['number' => $quote->number];
        $state = $this->states->of($quote);

        if ($state === QuoteState::Draft || $state === QuoteState::Sent) {
            return null;
        }

        return match ($state) {
            QuoteState::Superseded => __('Quote :number was replaced by another quote.', $number),
            QuoteState::Cancelled => __('Quote :number was withdrawn.', $number),
            QuoteState::Expired => __('Quote :number was valid until :date.', [...$number, 'date' => (string) $this->formatter->day($quote->valid_until)]),
            QuoteState::Accepted => __('Quote :number was accepted, and its link has expired.', $number),
        };
    }
}
