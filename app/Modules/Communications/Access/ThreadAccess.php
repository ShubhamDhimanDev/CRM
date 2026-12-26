<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Contacts\Models\Contact;

/**
 * Who may read a conversation (DES-0012 "Authorization & tenancy"): whoever
 * may view its deal or one of its contacts, and the owner of the mailbox. A
 * private one only the owner of the mailbox, whatever role the reader has.
 */
class ThreadAccess
{
    public function mayRead(User $user, EmailThread $thread): bool
    {
        if ($this->isOwner($user, $thread)) {
            return true;
        }

        if ($thread->is_private) {
            return false;
        }

        if ($thread->context !== null && $user->can('view', $thread->context)) {
            return true;
        }

        return $thread->contacts->contains(fn (Contact $contact): bool => $user->can('view', $contact));
    }

    /**
     * Whether the conversation is in the user's own mailbox.
     */
    public function isOwner(User $user, EmailThread $thread): bool
    {
        return $thread->mailbox->user_id === $user->id;
    }
}
