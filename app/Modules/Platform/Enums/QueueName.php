<?php

namespace App\Modules\Platform\Enums;

/**
 * The named queues every install uses from day one (ADR-0004 section 6, DES-0008 "Queues and scheduler").
 *
 * Cases are declared in worker priority order: a worker that serves several
 * queues takes jobs from the first non-empty queue in this order.
 */
enum QueueName: string
{
    /**
     * Inbound provider calls (DES-0004).
     */
    case Webhooks = 'webhooks';

    /**
     * Staff notifications, agenda emails and customer emails.
     */
    case Notifications = 'notifications';

    /**
     * Lead submission processing, quick listeners and user-triggered PDF rendering.
     */
    case Default = 'default';

    /**
     * Rule evaluation and timed automation steps.
     */
    case Automation = 'automation';

    /**
     * Outbound provider calls (DES-0004).
     */
    case Integrations = 'integrations';

    /**
     * CSV imports and large upgrade back-fills.
     */
    case Imports = 'imports';

    /**
     * Queued exports and heavy report queries.
     */
    case Reports = 'reports';

    /**
     * Every queue name in priority order, as the `--queue` option of a worker expects it.
     */
    public static function priorityList(): string
    {
        return implode(',', array_column(self::cases(), 'value'));
    }
}
