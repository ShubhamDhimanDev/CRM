<?php

namespace App\Modules\Leads\Enums;

/**
 * What became of an inbound attempt (DES-0007 "Leads", K8).
 */
enum SubmissionStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Created = 'created';
    case Attached = 'attached';
    case RejectedSpam = 'rejected_spam';
    case RejectedInvalid = 'rejected_invalid';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Form not finished yet',
            self::Pending => 'Waiting',
            self::Created => 'New lead',
            self::Attached => 'Added to an open lead',
            self::RejectedSpam => 'Rejected as spam',
            self::RejectedInvalid => 'Rejected as invalid',
            self::Failed => 'Failed',
        };
    }

    /**
     * Rejected attempts, kept for a shorter time (DES-0007 "Leads").
     */
    public function isRejected(): bool
    {
        return $this === self::RejectedSpam || $this === self::RejectedInvalid;
    }
}
