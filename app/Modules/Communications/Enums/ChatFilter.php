<?php

namespace App\Modules\Communications\Enums;

/**
 * Which chats the list shows.
 */
enum ChatFilter: string
{
    case Open = 'open';

    case Unread = 'unread';

    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Unread => 'Unread',
            self::Done => 'Done',
        };
    }
}
