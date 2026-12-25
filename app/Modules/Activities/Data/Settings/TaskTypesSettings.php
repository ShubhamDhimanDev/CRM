<?php

namespace App\Modules\Activities\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `activities.task_types` (DES-0007 "Settings groups"): the kinds of
 * task people choose from, and whether completing one counts as a contact
 * with the customer. A task keeps the key of a type that was removed later.
 */
final class TaskTypesSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int KEY_MAX = 30;

    public const int LABEL_MAX = 50;

    public const int TYPES_MAX = 30;

    /**
     * @param  list<array{key: string, label: string, counts_as_contact: bool}>  $types
     */
    public function __construct(public readonly array $types) {}

    public static function group(): string
    {
        return 'activities.task_types';
    }

    public static function defaults(): array
    {
        return ['types' => self::defaultTypes()];
    }

    public static function rules(): array
    {
        return [
            'types' => ['required', 'list', 'max:'.self::TYPES_MAX],
            'types.*.key' => ['required', 'string', 'max:'.self::KEY_MAX, 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'types.*.label' => ['required', 'string', 'max:'.self::LABEL_MAX],
            'types.*.counts_as_contact' => ['required', 'boolean'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $types = [];

        foreach (self::arrayValue($values['types'] ?? null) as $type) {
            $type = self::arrayValue($type);
            $key = self::stringValue($type['key'] ?? null, '');

            if ($key !== '') {
                $types[] = [
                    'key' => $key,
                    'label' => self::stringValue($type['label'] ?? null, $key),
                    'counts_as_contact' => self::boolValue($type['counts_as_contact'] ?? null, false),
                ];
            }
        }

        return new self($types === [] ? self::defaultTypes() : $types);
    }

    public function toArray(): array
    {
        return ['types' => $this->types];
    }

    /**
     * The types to choose from, in their order.
     *
     * @return list<array{key: string, label: string}>
     */
    public function options(): array
    {
        return array_map(fn (array $type): array => ['key' => $type['key'], 'label' => $type['label']], $this->types);
    }

    public function has(string $key): bool
    {
        return in_array($key, array_column($this->types, 'key'), true);
    }

    /**
     * The type's label, or its key when it was removed.
     */
    public function label(string $key): string
    {
        return array_column($this->types, 'label', 'key')[$key] ?? $key;
    }

    public function countsAsContact(string $key): bool
    {
        return array_column($this->types, 'counts_as_contact', 'key')[$key] ?? false;
    }

    /**
     * @return list<array{key: string, label: string, counts_as_contact: bool}>
     */
    private static function defaultTypes(): array
    {
        return [
            ['key' => 'call', 'label' => 'Call', 'counts_as_contact' => true],
            ['key' => 'email', 'label' => 'Email', 'counts_as_contact' => true],
            ['key' => 'message', 'label' => 'Message', 'counts_as_contact' => true],
            ['key' => 'site_visit', 'label' => 'Site visit', 'counts_as_contact' => false],
            ['key' => 'other', 'label' => 'Other', 'counts_as_contact' => false],
        ];
    }
}
