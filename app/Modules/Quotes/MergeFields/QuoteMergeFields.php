<?php

namespace App\Modules\Quotes\MergeFields;

use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Quotes\Models\Quote;
use InvalidArgumentException;

/**
 * The merge fields `quote.*` (DES-0009 "Merge fields"). The address is that of
 * the active public link, which sending the quote makes.
 */
class QuoteMergeFields implements MergeFieldProvider
{
    public static function namespace(): string
    {
        return 'quote';
    }

    public static function fields(): array
    {
        return [
            new MergeField('number', 'Quote number'),
            new MergeField('title', 'Quote title'),
            new MergeField('total', 'Total', MergeFieldType::Money),
            new MergeField('net_total', 'Total without tax', MergeFieldType::Money),
            new MergeField('tax_total', 'Tax', MergeFieldType::Money),
            new MergeField('valid_until', 'Valid until', MergeFieldType::Date),
            new MergeField('accept_url', 'Link to view and accept the quote', MergeFieldType::Url),
        ];
    }

    public static function recordClass(): ?string
    {
        return Quote::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof Quote) {
            throw new InvalidArgumentException('The merge fields [quote] need a Quote.');
        }

        return [
            'number' => $record->number,
            'title' => $record->title,
            'total' => $record->total,
            'net_total' => $record->net_total,
            'tax_total' => $record->tax_total,
            'valid_until' => $record->valid_until,
            'accept_url' => PublicLink::query()->for($record, Quote::LINK_PURPOSE)->active()->latest('id')->first()?->url(),
        ];
    }

    public function samples(): array
    {
        return [
            'number' => 'Q-00042',
            'title' => 'Example quote',
            'total' => Money::of(1375),
            'net_total' => Money::of(1250),
            'tax_total' => Money::of(125),
            'valid_until' => now()->addDays(30),
            'accept_url' => url('/p/example'),
        ];
    }
}
