<?php

namespace App\Modules\Leads\Data;

/**
 * One field of a form source as an administrator maps it (DES-0007 K18):
 * the name the website posts, where it goes (`FieldTargets`), and how the
 * embedded form shows it.
 */
final readonly class FormFieldDefinition
{
    /**
     * @param  string|null  $label  Null means the target's own label
     */
    public function __construct(
        public string $name,
        public string $target,
        public ?string $label = null,
        public bool $isRequired = false,
    ) {}
}
