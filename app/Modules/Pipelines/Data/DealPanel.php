<?php

namespace App\Modules\Pipelines\Data;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use Closure;

/**
 * A panel another module adds to the deal page (TASK-0051): for example
 * Quotes' quotes, Scheduling's bookings or Leads' attribution. The page
 * renders `component` from the module's frontend with `props`.
 */
final readonly class DealPanel
{
    /**
     * @param  string  $module  The owning module; the panel is left out while it is off
     * @param  string  $component  The frontend component, for example `quotes/deal-quotes-panel`
     * @param  Closure(Deal, User): (array<string, mixed>|null)  $props  Null leaves the panel out for this deal
     * @param  string|null  $permission  An ability the user needs; a scoped one passes at any scope
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $module,
        public string $component,
        public Closure $props,
        public int $order = 100,
        public ?string $permission = null,
    ) {}
}
