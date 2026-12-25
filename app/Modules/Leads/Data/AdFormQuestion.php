<?php

namespace App\Modules\Leads\Data;

/**
 * A question of an ad platform's lead form.
 */
final readonly class AdFormQuestion
{
    /**
     * @param  string  $name  What the platform calls the answer, the same as in `AdLead::$answers`
     * @param  string|null  $target  Where the answer usually goes (`FieldTargets`); null when only the administrator can tell
     */
    public function __construct(
        public string $name,
        public ?string $label = null,
        public ?string $target = null,
    ) {}
}
