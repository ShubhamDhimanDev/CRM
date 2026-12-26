<?php

namespace App\Modules\Communications\Data;

/**
 * New emails since a cursor.
 */
final readonly class MailboxChanges
{
    /**
     * @param  list<string>  $ids  The provider's ids of the emails
     * @param  string  $cursor  Where to go on once these are stored
     * @param  bool  $hasMore  Whether more are waiting behind that cursor
     */
    public function __construct(
        public array $ids,
        public string $cursor,
        public bool $hasMore = false,
    ) {}
}
