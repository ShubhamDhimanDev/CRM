<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Models\Tag;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tag suggestions while tagging and filtering (DES-0005 "Tags"): a prefix
 * match on the normalised name, which rides the unique index, in name
 * order. The vocabulary is shared by the whole install, so any user who
 * may tag or filter a list may see it.
 */
class TagSearch
{
    /**
     * The most suggestions one search returns.
     */
    public const int LIMIT = 20;

    /**
     * Tags whose name starts with the given text, case-insensitively; an
     * empty text returns the first tags by name.
     *
     * @return Collection<int, Tag>
     */
    public function search(string $prefix, int $limit = self::LIMIT): Collection
    {
        return Tag::query()
            ->named($prefix)
            ->orderBy('normalized_name')
            ->limit(max(1, min($limit, self::LIMIT)))
            ->get(['id', 'name', 'colour']);
    }
}
