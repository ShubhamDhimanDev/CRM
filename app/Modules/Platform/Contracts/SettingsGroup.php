<?php

namespace App\Modules\Platform\Contracts;

/**
 * One install-wide settings group: a typed, final class with readonly
 * properties, stored as one `settings` row (DES-0002 S1-S3).
 *
 * The owning module defines the class in its `Data/Settings` folder and
 * names the group `<module-key>.<group>`. Read it through `Contracts\Settings`;
 * write it only through `Actions\UpdateSettings`.
 */
interface SettingsGroup
{
    /**
     * The group key, `<module-key>.<group>` in snake_case (at most 100 characters).
     */
    public static function group(): string;

    /**
     * Every key of the group with its default value. Stored values are merged
     * over these on read, so a key added by an upgrade gets its default.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array;

    /**
     * Validation rules for the whole group payload (array-style rules).
     *
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /**
     * Builds the group from defaults merged with stored or validated values.
     *
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(array $values): static;

    /**
     * The payload as stored: every key of `defaults()`, plain JSON data.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
