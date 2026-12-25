<?php

namespace App\Modules\Quotes;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Quotes (DES-0001, DES-0009): the quotes of a deal, from the draft to the
 * online acceptance.
 *
 * Optional.
 */
class QuotesModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'quotes';
    }

    public static function label(): string
    {
        return 'Quotes';
    }

    public static function description(): string
    {
        return 'Quotes written from the catalogue, sent as PDF and accepted online.';
    }

    public static function icon(): string
    {
        return 'file-text';
    }

    public static function isCore(): bool
    {
        return false;
    }

    public static function enabledByDefault(): bool
    {
        return true;
    }

    public static function dependencies(): array
    {
        return [
            'platform' => DependencyKind::Hard,
            'notifications' => DependencyKind::Hard,
            'contacts' => DependencyKind::Hard,
            'activities' => DependencyKind::Hard,
            'catalogue' => DependencyKind::Hard,
            'pipelines' => DependencyKind::Hard,
            'communications' => DependencyKind::Hard,
            'automation' => DependencyKind::Hard,
        ];
    }
}
