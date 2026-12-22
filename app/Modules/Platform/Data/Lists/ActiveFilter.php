<?php

namespace App\Modules\Platform\Data\Lists;

use App\Modules\Platform\Enums\FilterOperator;

/**
 * One applied list filter: a filter key, an operator and a value (DES-0005
 * C8). Saved views store it as `{filter, operator, value}`.
 */
final readonly class ActiveFilter
{
    /**
     * @param  string|list<string>|null  $value  Null for operators without a value
     */
    public function __construct(
        public string $filter,
        public FilterOperator $operator,
        public string|array|null $value = null,
    ) {}

    /**
     * @return array{filter: string, operator: string, value?: string|list<string>}
     */
    public function toArray(): array
    {
        $filter = ['filter' => $this->filter, 'operator' => $this->operator->value];

        if ($this->value !== null) {
            $filter['value'] = $this->value;
        }

        return $filter;
    }
}
