<?php

namespace App\Modules\Communications\Contracts;

use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Enums\MergeFieldType;

/**
 * The merge fields of one namespace, such as `contact.*` (DES-0008
 * "Templates and merge fields"). Register the class in
 * `MergeFieldProviderRegistry`.
 *
 * Offer only what the customer may read: whoever edits templates can put
 * every field in an email.
 *
 * @phpstan-import-type MergeValue from MergeFieldProviderRegistry
 */
interface MergeFieldProvider
{
    public static function namespace(): string;

    /**
     * @return list<MergeField>
     */
    public static function fields(): array;

    /**
     * The class `values()` reads; null when the values belong to the install.
     *
     * @return class-string|null
     */
    public static function recordClass(): ?string;

    /**
     * The value of each field, by key, in the form its `MergeFieldType`
     * names. Null and an empty text print the fallback.
     *
     * @param  object|null  $record  A `recordClass()`, or null when that is null
     * @return array<string, MergeValue>
     */
    public function values(?object $record): array;

    /**
     * Made-up values for a preview, in the same form.
     *
     * @return array<string, MergeValue>
     *
     * @see MergeFieldType
     */
    public function samples(): array;
}
