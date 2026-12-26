<?php

namespace App\Modules\Platform\Data;

use App\Models\User;
use Closure;

/**
 * A part of the dashboard page a module adds, such as Reporting's sales
 * figures. The page renders `component` from the module's frontend with
 * `props`, which are read after the page itself has opened.
 */
final readonly class DashboardSection
{
    /**
     * @param  string  $module  The owning module; the section is left out while it is off
     * @param  string  $component  The frontend component, for example `reporting/sales-dashboard`
     * @param  Closure(User): (array<string, mixed>|null)  $props  Null leaves the section out for this user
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
