<?php

namespace App\Modules\Communications\Data;

use App\Modules\Communications\Enums\MergeFieldType;

/**
 * One field a template can use, as `{{ <namespace>.<key> }}`.
 */
final readonly class MergeField
{
    /**
     * @param  string  $key  snake_case, unique within its namespace
     * @param  string  $label  Shown in the list of fields of the editor
     */
    public function __construct(
        public string $key,
        public string $label,
        public MergeFieldType $type = MergeFieldType::Text,
    ) {}
}
