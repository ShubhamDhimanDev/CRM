<?php

namespace App\Modules\Platform\Data\Lists;

/**
 * A list state read from an address or a saved view, with the keys of the
 * saved filters, columns and sort that no longer resolve (an archived custom
 * field, a disabled module) and were left out (DES-0005 "Stale content").
 */
final readonly class ResolvedListState
{
    /**
     * @param  list<string>  $staleKeys
     */
    public function __construct(
        public ListState $state,
        public array $staleKeys = [],
    ) {}
}
