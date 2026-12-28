<?php

namespace App\Modules\Platform\Enums;

/**
 * Where an audited change was made (DES-0003 "Audit log").
 */
enum AuditSource: string
{
    /**
     * A browser request.
     */
    case Web = 'web';

    /**
     * A job processed by a queue worker.
     */
    case Queue = 'queue';

    /**
     * An Artisan command or a scheduled task.
     */
    case Console = 'console';

    /**
     * Inbound webhook processing (DES-0004).
     */
    case Webhook = 'webhook';

    /**
     * Claude, working for the signed-in user (DES-0014).
     */
    case Assistant = 'assistant';
}
