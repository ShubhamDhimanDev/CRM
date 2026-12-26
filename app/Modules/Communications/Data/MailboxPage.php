<?php

namespace App\Modules\Communications\Data;

/**
 * One page of the emails since a moment.
 */
final readonly class MailboxPage
{
    /**
     * @param  list<string>  $ids  The provider's ids of the emails
     */
    public function __construct(
        public array $ids,
        public ?string $nextPage = null,
    ) {}
}
