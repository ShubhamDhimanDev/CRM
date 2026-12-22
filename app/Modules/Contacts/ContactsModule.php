<?php

namespace App\Modules\Contacts;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Contacts (DES-0001, DES-0007): the people the business deals with, with a
 * normalised email and phone, duplicate matching and merge.
 *
 * Core: deals, timelines and tasks all hang off a contact, so it cannot be
 * switched off. It depends on Platform only; modules above it reach back
 * through contracts it owns (`ContactMergeParticipant`,
 * `ContactAccessContributor`, DES-0001 D5).
 */
class ContactsModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'contacts';
    }

    public static function label(): string
    {
        return 'Contacts';
    }

    public static function description(): string
    {
        return 'The people you deal with: their details, duplicates and merging.';
    }

    public static function icon(): string
    {
        return 'contact';
    }

    public static function isCore(): bool
    {
        return true;
    }

    public static function enabledByDefault(): bool
    {
        return true;
    }

    public static function dependencies(): array
    {
        return ['platform' => DependencyKind::Hard];
    }
}
