<?php

namespace App\Modules\Platform\Contracts;

use InvalidArgumentException;

/**
 * The custom field types of the install (DES-0005 C6, ADR-0006 section 7).
 *
 * Bound as a singleton by Platform, which registers the six core types
 * (`text`, `number`, `date`, `select`, `multi_select`, `boolean`). Packs use
 * registered types only; extensions add their own from their provider's
 * `boot()`:
 *
 * ```php
 * $this->callAfterResolving(CustomFieldTypeRegistry::class, fn (CustomFieldTypeRegistry $types) => $types->register(new VinType));
 * ```
 *
 * A type picks its input and display components from the fixed frontend
 * sets below; custom components are a later step.
 */
final class CustomFieldTypeRegistry
{
    /**
     * Frontend input components in `resources/js/components/platform/custom-fields/`.
     *
     * @var list<string>
     */
    public const array INPUT_COMPONENTS = ['text', 'number', 'date', 'select', 'multi-select', 'checkbox'];

    /**
     * Frontend display components.
     *
     * @var list<string>
     */
    public const array DISPLAY_COMPONENTS = ['text', 'number', 'date', 'badge', 'badges', 'yes-no', 'link', 'email', 'phone'];

    /**
     * The width of `custom_fields.type`.
     */
    public const int KEY_MAX_LENGTH = 30;

    private const string KEY_PATTERN = '/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/';

    /**
     * Types keyed by type key, in registration order.
     *
     * @var array<string, CustomFieldType>
     */
    private array $types = [];

    /**
     * Registers one or more types.
     *
     * @throws InvalidArgumentException when a type is malformed or its key is already registered
     */
    public function register(CustomFieldType ...$types): void
    {
        foreach ($types as $type) {
            $this->assertValid($type);

            $this->types[$type->key()] = $type;
        }
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->types);
    }

    /**
     * @throws InvalidArgumentException when no type has this key
     */
    public function get(string $key): CustomFieldType
    {
        return $this->types[$key] ?? throw new InvalidArgumentException("Custom field type [{$key}] is not registered.");
    }

    /**
     * Every type keyed by type key, in registration order.
     *
     * @return array<string, CustomFieldType>
     */
    public function all(): array
    {
        return $this->types;
    }

    /**
     * Every registered type key.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->types);
    }

    /**
     * The names of the type's settings, such as `max_length`: what a
     * definition's `config` may hold.
     *
     * @return list<string>
     */
    public function settingsOf(string $key): array
    {
        $settings = [];

        foreach (array_keys($this->get($key)->configRules()) as $attribute) {
            if (str_starts_with($attribute, 'config.')) {
                $settings[] = substr($attribute, strlen('config.'));
            }
        }

        return $settings;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertValid(CustomFieldType $type): void
    {
        $key = $type->key();

        if (preg_match(self::KEY_PATTERN, $key) !== 1 || strlen($key) > self::KEY_MAX_LENGTH) {
            throw new InvalidArgumentException("Custom field type key [{$key}] must be lower-case snake_case of at most ".self::KEY_MAX_LENGTH.' characters.');
        }

        if ($this->has($key)) {
            throw new InvalidArgumentException("Custom field type [{$key}] is already registered.");
        }

        if (trim($type->label()) === '') {
            throw new InvalidArgumentException("Custom field type [{$key}] needs a label.");
        }

        if (! in_array($type->input(), self::INPUT_COMPONENTS, true)) {
            throw new InvalidArgumentException("Custom field type [{$key}] uses the unknown input component [{$type->input()}]; pick one of: ".implode(', ', self::INPUT_COMPONENTS).'.');
        }

        if (! in_array($type->display(), self::DISPLAY_COMPONENTS, true)) {
            throw new InvalidArgumentException("Custom field type [{$key}] uses the unknown display component [{$type->display()}]; pick one of: ".implode(', ', self::DISPLAY_COMPONENTS).'.');
        }
    }
}
