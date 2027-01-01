<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Communications\Access\ChatAccess;
use App\Modules\Communications\Access\ThreadAccess;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\EmailThread;

/**
 * Whether a user may answer the customer in a chat or an email conversation,
 * for other modules that help with the answer (DES-0045).
 */
class MayAnswer
{
    public function __construct(
        private readonly ChatAccess $chats,
        private readonly ThreadAccess $threads,
    ) {}

    public function chat(User $user, Chat $chat): bool
    {
        return $this->chats->mayUse($user, $chat);
    }

    public function email(User $user, EmailThread $thread): bool
    {
        return $this->threads->isOwner($user, $thread);
    }
}
