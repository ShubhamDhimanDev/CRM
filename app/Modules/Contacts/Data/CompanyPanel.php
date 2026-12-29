<?php

namespace App\Modules\Contacts\Data;

use App\Models\User;
use App\Modules\Contacts\Models\Company;
use Closure;

/**
 * A panel another module adds to the company page (DES-0026), such as
 * Billing's credit. The page renders `component` from the module's frontend
 * with `props`.
 */
final readonly class CompanyPanel
{
    /**
     * @param  string  $module  The owning module; the panel is left out while it is off
     * @param  string  $component  The frontend component, for example `billing/company-credit`
     * @param  Closure(Company, User): (array<string, mixed>|null)  $props  Null leaves the panel out for this company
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
