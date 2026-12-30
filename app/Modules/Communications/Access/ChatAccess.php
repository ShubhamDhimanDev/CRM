<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Communications\Models\Chat;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may read and answer a chat (DES-0036 "Who sees what"): whoever holds
 * `communications.chat.use` and may view its contact, which includes the
 * contacts of deals they may view.
 */
class ChatAccess
{
    public function mayUse(User $user, Chat $chat): bool
    {
        return $user->can(Chat::PERMISSION) && ! $chat->contact->trashed() && $user->can('view', $chat->contact);
    }

    /**
     * The chats of the contacts a user can see.
     *
     * @return Builder<Chat>
     */
    public function visibleTo(User $user): Builder
    {
        return Chat::query()->whereIn('contact_id', Contact::query()->visibleTo($user, Contact::VIEW_PERMISSION)->select('contacts.id'));
    }
}
