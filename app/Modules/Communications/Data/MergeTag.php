<?php

namespace App\Modules\Communications\Data;

/**
 * A tag found in a template: `{{ namespace.field }}`, or
 * `{{ namespace.field | "fallback" }}`.
 */
final readonly class MergeTag
{
    /**
     * @param  string  $source  The tag as it was written
     * @param  string  $fallback  Used when the field is empty
     */
    public function __construct(
        public string $source,
        public string $namespace,
        public string $field,
        public string $fallback = '',
    ) {}
}
