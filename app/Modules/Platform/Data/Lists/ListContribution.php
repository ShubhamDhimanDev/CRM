<?php

namespace App\Modules\Platform\Data\Lists;

/**
 * Columns and filters another module (or an extension) adds to a list
 * (DES-0005 "List registry"), for example Leads adding `leads.channel` to
 * `pipelines.deals`. They are hidden while that module is switched off.
 */
final readonly class ListContribution
{
    /**
     * @param  string  $module  The contributing module's key
     * @param  list<ListColumn>  $columns
     * @param  list<ListFilter>  $filters
     */
    public function __construct(
        public string $module,
        public array $columns = [],
        public array $filters = [],
    ) {}
}
