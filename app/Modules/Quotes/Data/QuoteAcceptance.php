<?php

namespace App\Modules\Quotes\Data;

/**
 * Who accepts a quote online: the typed name, and where the request came
 * from.
 */
final readonly class QuoteAcceptance
{
    public function __construct(
        public string $name,
        public ?string $ipAddress,
        public ?string $userAgent,
    ) {}
}
