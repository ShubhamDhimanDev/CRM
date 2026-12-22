<?php

namespace App\Modules\Pipelines\Enums;

/**
 * A deal's status, stored next to its stage and always equal to the stage's
 * type (DES-0007 K4), so lists filter by status without joining stages.
 */
enum DealStatus: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Won => 'Won',
            self::Lost => 'Lost',
        };
    }

    public function isClosed(): bool
    {
        return $this !== self::Open;
    }
}
