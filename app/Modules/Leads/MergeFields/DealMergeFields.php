<?php

namespace App\Modules\Leads\MergeFields;

use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Money;
use InvalidArgumentException;

/**
 * The merge fields `deal.*`. They live here because Pipelines does not know
 * Communications (DES-0001).
 */
class DealMergeFields implements MergeFieldProvider
{
    public static function namespace(): string
    {
        return 'deal';
    }

    public static function fields(): array
    {
        return [
            new MergeField('title', 'Deal title'),
            new MergeField('value', 'Deal value', MergeFieldType::Money),
            new MergeField('owner_name', 'Name of the person responsible'),
            new MergeField('owner_email', 'Email of the person responsible'),
        ];
    }

    public static function recordClass(): ?string
    {
        return Deal::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof Deal) {
            throw new InvalidArgumentException('The merge fields [deal] need a Deal.');
        }

        return [
            'title' => $record->title,
            'value' => $record->value,
            'owner_name' => $record->owner?->name,
            'owner_email' => $record->owner?->email,
        ];
    }

    public function samples(): array
    {
        return [
            'title' => 'Example deal',
            'value' => Money::of(1250),
            'owner_name' => 'Sam Sample',
            'owner_email' => 'sam@example.com',
        ];
    }
}
