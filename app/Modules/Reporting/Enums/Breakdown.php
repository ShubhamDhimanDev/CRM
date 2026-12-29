<?php

namespace App\Modules\Reporting\Enums;

/**
 * What the figures of a report are split by.
 */
enum Breakdown: string
{
    case Owner = 'owner';
    case Source = 'source';
    case Channel = 'channel';
    case Campaign = 'campaign';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('By owner'),
            self::Source => __('By source'),
            self::Channel => __('By channel'),
            self::Campaign => __('By campaign'),
        };
    }

    /**
     * Whether ad spend is known by it.
     */
    public function hasAdSpend(): bool
    {
        return $this === self::Channel || $this === self::Campaign;
    }

    /**
     * The heading of the column with the names.
     */
    public function nameLabel(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Source => __('Source'),
            self::Channel => __('Channel'),
            self::Campaign => __('Campaign'),
        };
    }

    /**
     * The name of the row for deals without one.
     */
    public function emptyLabel(): string
    {
        return match ($this) {
            self::Owner => __('No owner'),
            self::Source, self::Channel => __('Not recorded'),
            self::Campaign => __('No campaign'),
        };
    }
}
