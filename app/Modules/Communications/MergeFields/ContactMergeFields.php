<?php

namespace App\Modules\Communications\MergeFields;

use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Contacts\Models\Contact;
use InvalidArgumentException;

/**
 * The merge fields `contact.*`: the customer the message goes to.
 */
class ContactMergeFields implements MergeFieldProvider
{
    public static function namespace(): string
    {
        return 'contact';
    }

    public static function fields(): array
    {
        return [
            new MergeField('first_name', 'First name'),
            new MergeField('last_name', 'Last name'),
            new MergeField('full_name', 'Full name'),
            new MergeField('email', 'Email'),
            new MergeField('phone', 'Phone'),
        ];
    }

    public static function recordClass(): ?string
    {
        return Contact::class;
    }

    public function values(?object $record): array
    {
        if (! $record instanceof Contact) {
            throw new InvalidArgumentException('The merge fields [contact] need a Contact.');
        }

        return [
            'first_name' => $record->first_name,
            'last_name' => $record->last_name,
            'full_name' => $record->display_name,
            'email' => $record->email,
            'phone' => $record->phone,
        ];
    }

    public function samples(): array
    {
        return [
            'first_name' => 'Alex',
            'last_name' => 'Example',
            'full_name' => 'Alex Example',
            'email' => 'alex@example.com',
            'phone' => '+1 555 0100',
        ];
    }
}
