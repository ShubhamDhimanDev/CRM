<?php

namespace App\Modules\Billing\Data;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use Closure;

/**
 * A panel another module adds to the invoice page (TASK-0110): Payments shows
 * its payments there, because Billing does not know them. The page renders
 * `component` from the module's frontend with `props`.
 */
final readonly class InvoicePanel
{
    /**
     * @param  string  $module  The owning module; the panel is left out while it is off
     * @param  string  $component  The frontend component, for example `payments/invoice-payments`
     * @param  Closure(Invoice, User): (array<string, mixed>|null)  $props  Null leaves the panel out for this invoice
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
