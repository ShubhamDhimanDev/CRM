<?php

namespace App\Modules\Leads\Enums;

/**
 * How an assignment rule picks the owner (DES-0007 "Leads", #17):
 * in turn among its users, or always its one user.
 */
enum AssignmentStrategy: string
{
    case RoundRobin = 'round_robin';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::RoundRobin => 'In turn',
            self::Fixed => 'Always the same user',
        };
    }
}
