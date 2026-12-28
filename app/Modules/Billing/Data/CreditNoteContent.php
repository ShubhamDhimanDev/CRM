<?php

namespace App\Modules\Billing\Data;

/**
 * A credit note as a person entered it, before it is checked.
 */
final readonly class CreditNoteContent
{
    /**
     * @param  array<int, string>  $amounts  What to credit with tax, a plain decimal such as `27.50`, by the id of the invoice line; an empty text or zero leaves the line out
     */
    public function __construct(
        public string $reason,
        public array $amounts,
    ) {}
}
