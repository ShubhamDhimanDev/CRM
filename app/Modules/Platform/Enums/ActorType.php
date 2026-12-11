<?php

namespace App\Modules\Platform\Enums;

/**
 * Who caused an audited change (DES-0003 "Audit log").
 */
enum ActorType: string
{
    /**
     * A signed-in staff user; `actor_id` points at the user.
     */
    case User = 'user';

    /**
     * The application itself: a console command, a scheduled task or a queued job with no user behind it.
     */
    case System = 'system';

    /**
     * A customer acting through a signed link (quote acceptance, payment).
     */
    case Customer = 'customer';

    /**
     * An external provider, for example a webhook (DES-0004).
     */
    case Integration = 'integration';
}
