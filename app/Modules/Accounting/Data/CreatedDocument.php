<?php

namespace App\Modules\Accounting\Data;

use App\Modules\Platform\Data\Money;

/**
 * An invoice or credit note at the accounting system.
 */
final readonly class CreatedDocument
{
    /**
     * @param  Money  $total  What it adds up to there
     */
    public function __construct(public string $id, public Money $total) {}
}
