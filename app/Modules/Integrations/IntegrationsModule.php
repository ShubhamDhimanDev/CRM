<?php

namespace App\Modules\Integrations;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Integrations (DES-0001, DES-0004): connections to outside providers with
 * encrypted credentials and their health, the provider registry and the
 * adapters registered by capability. Consumers never import this module:
 * they resolve adapters through container tags keyed by their own contract
 * (DES-0004 I1).
 *
 * Optional (DES-0001 D12): switching it off answers 404 on its pages, hides
 * them from the menu and stops its health checks and background work; adapters
 * report themselves unavailable, so consumers fall back as they do when no
 * provider is connected. Webhooks are still accepted, but stored as ignored
 * until someone replays them. No module may depend on this one.
 */
class IntegrationsModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'integrations';
    }

    public static function label(): string
    {
        return 'Integrations';
    }

    public static function description(): string
    {
        return 'Connections to outside services such as ad platforms, payment gateways, mailboxes and phone services, with their credentials and status.';
    }

    public static function icon(): string
    {
        return 'plug';
    }

    public static function isCore(): bool
    {
        return false;
    }

    public static function enabledByDefault(): bool
    {
        return true;
    }

    /**
     * Payments, Accounting, Scheduling and AI help are guarded: their adapters are available only
     * while they are switched on (`ProviderDefinition::$module`).
     */
    public static function dependencies(): array
    {
        return [
            'platform' => DependencyKind::Hard,
            'notifications' => DependencyKind::Hard,
            'activities' => DependencyKind::Hard,
            'communications' => DependencyKind::Hard,
            'leads' => DependencyKind::Hard,
            'payments' => DependencyKind::Guarded,
            'accounting' => DependencyKind::Guarded,
            'ai' => DependencyKind::Guarded,
            'scheduling' => DependencyKind::Guarded,
        ];
    }
}
