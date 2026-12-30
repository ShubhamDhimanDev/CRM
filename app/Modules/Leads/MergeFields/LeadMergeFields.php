<?php

namespace App\Modules\Leads\MergeFields;

use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadProduct;
use App\Modules\Pipelines\Models\Deal;
use InvalidArgumentException;

/**
 * The merge fields `lead.*`: how a deal came in. Empty for a deal without
 * attribution.
 */
class LeadMergeFields implements MergeFieldProvider
{
    public static function namespace(): string
    {
        return 'lead';
    }

    public static function fields(): array
    {
        return [
            new MergeField('captured_at', 'Time of the enquiry', MergeFieldType::DateTime),
            new MergeField('postcode', 'Postcode of the enquiry'),
            new MergeField('locality', 'Town of the enquiry'),
            new MergeField('products', 'Products they asked about'),
        ];
    }

    public static function recordClass(): ?string
    {
        return Deal::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof Deal) {
            throw new InvalidArgumentException('The merge fields [lead] need a Deal.');
        }

        $attribution = LeadAttribution::query()->where('deal_id', $record->id)->first();

        return [
            'captured_at' => $attribution?->captured_at,
            'postcode' => $attribution?->postcode,
            'locality' => $attribution?->locality,
            'products' => LeadProduct::query()->where('deal_id', $record->id)->orderBy('id')->pluck('name')->implode(', '),
        ];
    }

    public function samples(): array
    {
        return [
            'captured_at' => now()->subHour(),
            'postcode' => '12345',
            'locality' => 'Sampletown',
            'products' => 'Sample product',
        ];
    }
}
