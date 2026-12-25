<?php

namespace App\Modules\Leads\Data;

/**
 * A lead form on an ad platform.
 */
final readonly class AdForm
{
    /**
     * @param  string  $id  The platform's id of it
     * @param  bool  $isActive  Whether ads can still use it
     * @param  list<AdFormQuestion>  $questions
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public bool $isActive = true,
        public array $questions = [],
    ) {}
}
