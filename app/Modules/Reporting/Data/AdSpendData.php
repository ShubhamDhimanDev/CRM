<?php

namespace App\Modules\Reporting\Data;

/**
 * Ad spend as entered, for `SaveAdSpend`. The amount is a decimal string,
 * never a float.
 */
final readonly class AdSpendData
{
    /**
     * @param  string  $firstDay  `Y-m-d`
     * @param  string  $lastDay  `Y-m-d`, included
     * @param  string|null  $campaign  Null for spend on no campaign in particular
     */
    public function __construct(
        public string $firstDay,
        public string $lastDay,
        public string $channel,
        public ?string $campaign,
        public string $amount,
        public ?string $note = null,
    ) {}
}
