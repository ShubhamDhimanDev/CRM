<?php

namespace App\Modules\Leads\Enums;

/**
 * How a lead source receives leads (DES-0007 "Leads"). `Manual` and
 * `Import` sources cannot be deactivated or archived (K18).
 */
enum SourceType: string
{
    case Form = 'form';
    case AdPlatform = 'ad_platform';
    case Chat = 'chat';
    case Manual = 'manual';
    case Import = 'import';

    /**
     * Missed calls and SMS to the business number (DES-0034).
     */
    case Phone = 'phone';

    /**
     * Those customers send themselves, so that they wait for an answer.
     *
     * @return list<self>
     */
    public static function online(): array
    {
        return [self::Form, self::AdPlatform, self::Chat, self::Phone];
    }

    public function label(): string
    {
        return match ($this) {
            self::Form => 'Website form',
            self::AdPlatform => 'Ad platform',
            self::Chat => 'Messaging app',
            self::Manual => 'Manual entry',
            self::Import => 'Import',
            self::Phone => 'Phone',
        };
    }
}
