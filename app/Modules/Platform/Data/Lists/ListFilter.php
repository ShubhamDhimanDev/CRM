<?php

namespace App\Modules\Platform\Data\Lists;

use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A filter a list offers (DES-0005 "List registry"), addressed by a stable
 * key such as `stage`, `cf.<field_key>`, `tags` or `leads.channel`.
 *
 * `apply` limits the query for one operator and value; `ListQuery` has
 * already checked that the operator is one of `operators` and that the value
 * has the operator's shape (none, one string, or a list of strings), and
 * turns an `InvalidArgumentException` from `apply` into a validation error
 * on the value. `options` lists the values to choose from: a fixed list, or
 * a closure given the values the active filter names, for sets too large to
 * send whole (tags, users). `permission`, when set, hides the filter from
 * users without it.
 */
final readonly class ListFilter
{
    /**
     * @param  list<FilterOperator>  $operators
     * @param  Closure(Builder<Model>, FilterOperator, string|list<string>|null): mixed  $apply
     * @param  list<array{value: string, label: string}>|Closure(list<string>): list<array{value: string, label: string}>|null  $options
     */
    public function __construct(
        public string $key,
        public string $label,
        public ListFieldType $type,
        public array $operators,
        public Closure $apply,
        public array|Closure|null $options = null,
        public ?string $permission = null,
    ) {
        if ($operators === []) {
            throw new InvalidArgumentException("List filter [{$key}] needs at least one operator.");
        }
    }

    public function supports(FilterOperator $operator): bool
    {
        return in_array($operator, $this->operators, true);
    }

    /**
     * The options to send, given the values the active filters name.
     *
     * @param  list<string>  $activeValues
     * @return list<array{value: string, label: string}>|null
     */
    public function optionsFor(array $activeValues): ?array
    {
        return $this->options instanceof Closure ? ($this->options)($activeValues) : $this->options;
    }

    /**
     * @param  list<string>  $activeValues
     * @return array{key: string, label: string, type: string, operators: list<string>, options: list<array{value: string, label: string}>|null}
     */
    public function toArray(array $activeValues = []): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type->value,
            'operators' => array_map(fn (FilterOperator $operator): string => $operator->value, $this->operators),
            'options' => $this->optionsFor($activeValues),
        ];
    }
}
