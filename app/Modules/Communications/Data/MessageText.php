<?php

namespace App\Modules\Communications\Data;

/**
 * An email text that is not in the template library, such as one of an email
 * sequence: Markdown with the merge tags of its template.
 */
final readonly class MessageText
{
    public function __construct(
        public string $subject,
        public string $body,
    ) {}
}
