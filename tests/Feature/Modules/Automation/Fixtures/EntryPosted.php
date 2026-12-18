<?php

namespace Tests\Feature\Modules\Automation\Fixtures;

/**
 * A test event that carries the id of the user it is about.
 */
final readonly class EntryPosted
{
    public function __construct(public int $userId) {}
}
