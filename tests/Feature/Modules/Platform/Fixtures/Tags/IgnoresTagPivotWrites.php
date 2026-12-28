<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Tags;

use App\Modules\Platform\Models\Tag;
use Illuminate\Database\Query\Builder;

/**
 * A query grammar whose updates and deletes on the tag pivot match no rows.
 */
trait IgnoresTagPivotWrites
{
    public function compileUpdate(Builder $query, array $values): string
    {
        return parent::compileUpdate($this->matchingNothing($query), $values);
    }

    public function compileDelete(Builder $query): string
    {
        return parent::compileDelete($this->matchingNothing($query));
    }

    private function matchingNothing(Builder $query): Builder
    {
        return $query->from === Tag::PIVOT_TABLE ? $query->whereRaw('1 = 0') : $query;
    }
}
