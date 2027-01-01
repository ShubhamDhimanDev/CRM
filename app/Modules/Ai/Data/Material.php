<?php

namespace App\Modules\Ai\Data;

/**
 * What a deal's summary is written from.
 */
final readonly class Material
{
    /**
     * @param  list<int>  $emailThreadIds  The conversations whose emails are in it
     */
    public function __construct(
        public string $text,
        public array $emailThreadIds,
    ) {}
}
