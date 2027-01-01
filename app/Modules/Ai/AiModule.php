<?php

namespace App\Modules\Ai;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * AI help (DES-0045, #70): sums up a deal for staff, and drafts answers to
 * customers for staff to check and send.
 *
 * Optional, and does nothing until an AI service is connected. It knows the
 * service only through `Contracts\TextModel`, whose adapters are in
 * Integrations. Nothing is written unless somebody asks for it, and nothing
 * it writes reaches a customer by itself.
 */
class AiModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'ai';
    }

    public static function label(): string
    {
        return 'AI help';
    }

    public static function description(): string
    {
        return 'Sums up deals and drafts answers to customers with an AI service such as Claude.';
    }

    public static function icon(): string
    {
        return 'sparkles';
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
            'contacts' => DependencyKind::Hard,
            'activities' => DependencyKind::Hard,
            'pipelines' => DependencyKind::Hard,
            'communications' => DependencyKind::Hard,
        ];
    }
}
