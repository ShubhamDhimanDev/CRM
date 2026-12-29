<?php

namespace App\Modules\Platform\Enums;

/**
 * The headings of the admin panel menu, in display order (DES-0002
 * "Admin panel", groups row).
 *
 * Settings sections name their group with this enum; admin navigation
 * items name it by its value in `NavigationItem::$group`.
 */
enum AdminGroup: string
{
    case General = 'general';

    case Access = 'access';

    case Modules = 'modules';

    case Sales = 'sales';

    case Leads = 'leads';

    case Scheduling = 'scheduling';

    case Commerce = 'commerce';

    case Communications = 'communications';

    case Integrations = 'integrations';

    case System = 'system';

    case Extensions = 'extensions';

    /**
     * The heading shown to administrators.
     */
    public function label(): string
    {
        return match ($this) {
            self::General => 'General',
            self::Access => 'Users and access',
            self::Modules => 'Modules',
            self::Sales => 'Sales',
            self::Leads => 'Leads',
            self::Scheduling => 'Bookings and jobs',
            self::Commerce => 'Commerce',
            self::Communications => 'Communications',
            self::Integrations => 'Integrations',
            self::System => 'System',
            self::Extensions => 'Extensions',
        };
    }

    /**
     * The position of the group in the menu (lower first).
     */
    public function position(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
