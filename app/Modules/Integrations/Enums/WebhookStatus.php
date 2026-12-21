<?php

namespace App\Modules\Integrations\Enums;

/**
 * Where an inbound webhook is in the pipeline (DES-0004 I4).
 */
enum WebhookStatus: string
{
    /**
     * Verified and stored, waiting for its job.
     */
    case Received = 'received';

    /**
     * Its job started; it stays here while a failed try waits for the next one.
     */
    case Processing = 'processing';

    /**
     * Handled.
     */
    case Processed = 'processed';

    /**
     * The last try failed; it can be replayed.
     */
    case Failed = 'failed';

    /**
     * Stored but not handled, because Integrations or the module it is for
     * was switched off; it can be replayed.
     */
    case Ignored = 'ignored';

    /**
     * Whether its job may still handle it.
     */
    public function isOpen(): bool
    {
        return $this === self::Received || $this === self::Processing;
    }

    public function isReplayable(): bool
    {
        return $this === self::Failed || $this === self::Ignored;
    }
}
