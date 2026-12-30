<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Queries\ChatsOfContact;
use App\Modules\Contacts\Data\ContactPanel;
use App\Modules\Contacts\Models\Contact;

/**
 * The contact page's panel that leads to the chats with them (DES-0036).
 */
class ContactChatsPanel
{
    public function __construct(private readonly ChatsOfContact $chats) {}

    public function panel(): ContactPanel
    {
        return new ContactPanel(
            key: 'communications.chats',
            label: __('Chats'),
            module: CommunicationsModule::key(),
            component: 'communications/chats',
            props: fn (Contact $contact): ?array => $this->chats->panel($contact->id),
            order: 5,
            permission: Chat::PERMISSION,
        );
    }
}
