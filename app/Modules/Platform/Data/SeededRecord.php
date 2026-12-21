<?php

namespace App\Modules\Platform\Data;

use Illuminate\Database\Eloquent\Model;

/**
 * The record a pack item was seeded into or adopted, as stored in
 * `pack_records` (DES-0006 P5). Settings and module switches have a type at
 * most and no id.
 */
final readonly class SeededRecord
{
    /**
     * @param  string|null  $type  The morph alias of the record
     */
    public function __construct(
        public ?string $type = null,
        public ?int $id = null,
    ) {}

    public static function of(Model $record): self
    {
        $key = $record->getKey();

        return new self($record->getMorphClass(), is_int($key) ? $key : null);
    }
}
