<?php

namespace App\Modules\Communications\Data;

/**
 * What the provider calls an email it sent.
 */
final readonly class SentEmail
{
    public function __construct(public string $id, public string $threadId) {}
}
