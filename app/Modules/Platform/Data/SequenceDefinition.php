<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Enums\ResetPeriod;

/**
 * A kind of document number a module declares (DES-0009 "Numbering").
 */
final readonly class SequenceDefinition
{
    /**
     * @param  string  $key  `<module-key>.<document>`, for example `billing.invoice`
     * @param  string  $label  Shown in the numbering settings, for example "Invoices"
     * @param  string  $pattern  Used until a pack or an admin sets another
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $pattern,
        public ResetPeriod $resetPeriod = ResetPeriod::Never,
    ) {}

    /**
     * The module key, the first part of the key.
     */
    public function module(): string
    {
        return explode('.', $this->key)[0];
    }
}
