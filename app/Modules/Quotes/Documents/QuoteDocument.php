<?php

namespace App\Modules\Quotes\Documents;

use App\Modules\Catalogue\Data\PrintableLine;
use App\Modules\Catalogue\Queries\DocumentFormatter;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\DocumentBuilder;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\DocumentData;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * What the PDF of a quote prints (DES-0009 "PDF documents"). Customers read
 * it: cost prices and margins never belong here. A draft says that it is one.
 */
class QuoteDocument implements DocumentBuilder
{
    public const string KEY = 'quotes.quote';

    public function __construct(
        private readonly DocumentFormatter $formatter,
        private readonly CustomFields $customFields,
    ) {}

    public static function key(): string
    {
        return self::KEY;
    }

    public function data(Model $record): DocumentData
    {
        if (! $record instanceof Quote) {
            throw new InvalidArgumentException('The document ['.self::KEY.'] needs a Quote.');
        }

        return new DocumentData(
            title: $record->status === QuoteStatus::Draft ? __('Draft quote') : __('Quote'),
            number: $record->number,
            view: [
                'quoteTitle' => $record->title,
                'customer' => $this->formatter->addressee($record->contact->attributesToArray()),
                'dates' => $this->formatter->days([__('Date') => $record->issue_date, __('Valid until') => $record->valid_until]),
                'details' => $this->customFields->documentValues($record->deal),
                'intro' => $record->intro,
                ...$this->formatter->content(
                    lines: array_values($record->lines->map(fn (QuoteLine $line): PrintableLine => $line->printable())->all()),
                    currency: Currency::of($record->currency),
                    pricesIncludeTax: $record->prices_include_tax,
                    subtotal: $record->subtotal,
                    discountTotal: $record->discount_total,
                    netTotal: $record->net_total,
                    total: $record->total,
                    promotion: $record->promotion_name,
                ),
                'terms' => $record->terms,
            ],
        );
    }
}
