<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Models\PublicLink;

/**
 * Counts one view of a public link (DES-0009 "Public links"). The database
 * adds up, so two views at once are both counted.
 */
class RecordPublicLinkView
{
    public function handle(PublicLink $link): void
    {
        $now = now();

        PublicLink::query()->whereKey($link->id)->increment('view_count', 1, ['last_viewed_at' => $now]);
        PublicLink::query()->whereKey($link->id)->whereNull('first_viewed_at')->update(['first_viewed_at' => $now]);
    }
}
