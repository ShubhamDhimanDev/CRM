<?php

namespace App\Modules\Platform\Queries;

/**
 * The email addresses of the people who run the server of this install
 * (`QUEUE_FAILED_ALERT_MAIL_TO`): they hear of failed jobs and backups even
 * when the database or the queue is what failed.
 */
class OperatorAddresses
{
    /**
     * @return list<string>
     */
    public function all(): array
    {
        $configured = config('queue.failed_alert.mail_to');

        if (! is_string($configured)) {
            return [];
        }

        return array_values(array_filter(array_map(trim(...), explode(',', $configured))));
    }
}
