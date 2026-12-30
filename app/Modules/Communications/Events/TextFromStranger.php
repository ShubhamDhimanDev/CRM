<?php

namespace App\Modules\Communications\Events;

use App\Modules\Communications\Data\IncomingText;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An SMS came from a number no contact has (DES-0034). Nothing is stored yet;
 * Leads makes a lead of it.
 */
class TextFromStranger
{
    use Dispatchable;

    public function __construct(public readonly IncomingText $text) {}
}
