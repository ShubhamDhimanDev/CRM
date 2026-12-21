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
 * Optional (TASK-0031 acceptance criterion 4): switching it off answers 404
 * on its routes, hides its admin page and stops its health checks; adapters
 * report themselves unavailable, so consumers fall back as they do when no
 * provider is connected. DES-0001 lists the module as core; see the
 * TASK-0031 activity log for that open question.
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
        return 'Connections to outside services such as ad platforms, payment gateways and mailboxes, with their credentials and status.';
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
     * Phase 1 uses only Platform. DES-0001 also allows hard edges to
     * Notifications, Communications and Leads and a guarded edge to Payments;
     * they are declared when the code that uses them lands.
     */
    public static function dependencies(): array
    {
        return ['platform' => DependencyKind::Hard];
    }
}
