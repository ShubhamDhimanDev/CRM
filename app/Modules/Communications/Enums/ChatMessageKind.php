<?php

namespace App\Modules\Communications\Enums;

/**
 * What a message in a chat is (DES-0036).
 */
enum ChatMessageKind: string
{
    case Text = 'text';

    case Image = 'image';

    case Video = 'video';

    case Audio = 'audio';

    case Document = 'document';

    case Sticker = 'sticker';

    case Location = 'location';

    case Contact = 'contact';

    case Reaction = 'reaction';

    /**
     * What the app says about the customer, such as a new phone number.
     */
    case Notice = 'notice';

    /**
     * A text the provider approved before, which may start a conversation.
     */
    case Template = 'template';

    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Message',
            self::Image => 'Photo',
            self::Video => 'Video',
            self::Audio => 'Voice message or sound',
            self::Document => 'File',
            self::Sticker => 'Sticker',
            self::Location => 'Location',
            self::Contact => 'Contact card',
            self::Reaction => 'Reaction',
            self::Notice => 'Notice',
            self::Template => 'Template',
            self::Other => 'A message this CRM cannot show. Look at it on the phone.',
        };
    }

    /**
     * Whether somebody has to look at it: a thumbs up or a notice asks nothing.
     */
    public function needsAnswer(): bool
    {
        return ! in_array($this, [self::Reaction, self::Notice], true);
    }
}
