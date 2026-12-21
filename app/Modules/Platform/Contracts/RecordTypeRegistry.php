<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\Concerns\HasTags;
use App\Modules\Platform\Data\RecordType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use LogicException;

/**
 * The record types of the install (DES-0005 C5): one place for a model's
 * morph alias, labels and the shared engines it takes part in. Custom
 * fields, tags, lists and the audit viewer read it.
 *
 * Bound as a singleton by Platform. Each module (and extension) registers
 * its record types from its service provider's `boot()`; Phase 1 starts
 * with `contacts.contact`, `pipelines.deal` and `catalogue.item` in M1.
 */
final class RecordTypeRegistry
{
    /**
     * `<module-key>.<model>`; the module key may be `ext-<client-slug>` (ADR-0006).
     */
    private const string ALIAS_PATTERN = '/^(?:[a-z][a-z0-9]*(?:_[a-z0-9]+)*|ext-[a-z0-9]+(?:-[a-z0-9]+)*)\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/';

    /**
     * The width of `custom_fields.entity` and the morph type columns.
     */
    private const int ALIAS_MAX_LENGTH = 100;

    /**
     * Record types keyed by alias, in registration order.
     *
     * @var array<string, RecordType>
     */
    private array $types = [];

    /**
     * Registers one or more record types.
     *
     * @throws InvalidArgumentException when a record type is malformed or its alias is already registered
     */
    public function register(RecordType ...$types): void
    {
        foreach ($types as $type) {
            $this->assertValid($type);

            $this->types[$type->alias] = $type;
        }
    }

    public function has(string $alias): bool
    {
        return array_key_exists($alias, $this->types);
    }

    public function get(string $alias): ?RecordType
    {
        return $this->types[$alias] ?? null;
    }

    /**
     * Every record type keyed by alias, in registration order.
     *
     * @return array<string, RecordType>
     */
    public function all(): array
    {
        return $this->types;
    }

    /**
     * Whether admins may define custom fields for this alias.
     */
    public function supportsCustomFields(string $alias): bool
    {
        return $this->get($alias)?->customFields === true;
    }

    /**
     * The record types that take custom fields, keyed by alias.
     *
     * @return array<string, RecordType>
     */
    public function withCustomFields(): array
    {
        return array_filter($this->types, fn (RecordType $type): bool => $type->customFields);
    }

    /**
     * Whether records of this alias may be tagged.
     */
    public function supportsTags(string $alias): bool
    {
        return $this->get($alias)?->tags === true;
    }

    /**
     * Checks that every alias is its model's morph alias. Values are stored
     * under the morph alias and definitions under the registered one, so a
     * difference would hide a record type's custom fields and tags. Platform
     * calls it once all providers have booted: only then is the morph map
     * complete.
     *
     * @throws LogicException when an alias differs from the model's morph alias
     */
    public function assertAliasesMatchModels(): void
    {
        foreach ($this->types as $type) {
            $morphAlias = Relation::getMorphAlias($type->model);

            if ($morphAlias !== $type->alias) {
                throw new LogicException("Record type [{$type->alias}] must have the morph alias of its model [{$type->model}], which is [{$morphAlias}]. Register the same alias in the morph map (DES-0003 A9).");
            }
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertValid(RecordType $type): void
    {
        $alias = $type->alias;

        if (preg_match(self::ALIAS_PATTERN, $alias) !== 1 || strlen($alias) > self::ALIAS_MAX_LENGTH) {
            throw new InvalidArgumentException("Record type alias [{$alias}] must be `<module-key>.<model>` in lower-case snake_case, at most ".self::ALIAS_MAX_LENGTH.' characters (DES-0003 A9).');
        }

        if ($this->has($alias)) {
            throw new InvalidArgumentException("Record type [{$alias}] is already registered.");
        }

        if (trim($type->label) === '' || trim($type->pluralLabel) === '') {
            throw new InvalidArgumentException("Record type [{$alias}] needs a label and a plural label.");
        }

        if (! is_subclass_of($type->model, Model::class)) {
            throw new InvalidArgumentException("Record type [{$alias}] must name an Eloquent model, [{$type->model}] given.");
        }

        if ($type->customFields && ! in_array(HasCustomFields::class, class_uses_recursive($type->model), true)) {
            throw new InvalidArgumentException("Record type [{$alias}] takes custom fields, so [{$type->model}] must use ".HasCustomFields::class.'.');
        }

        if ($type->tags && ! in_array(HasTags::class, class_uses_recursive($type->model), true)) {
            throw new InvalidArgumentException("Record type [{$alias}] takes tags, so [{$type->model}] must use ".HasTags::class.'.');
        }
    }
}
