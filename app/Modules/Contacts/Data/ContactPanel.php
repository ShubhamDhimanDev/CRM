<?php

namespace App\Modules\Contacts\Data;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use Closure;

/**
 * A panel another module adds to the contact page (TASK-0068): for example
 * Pipelines' deals, later Quotes' quotes or Billing's invoices. The page
 * renders `component` from the module's frontend with `props`.
 */
final readonly class ContactPanel
{
    /**
     * @param  string  $module  The owning module; the panel is left out while it is off
     * @param  string  $component  The frontend component, for example `pipelines/contact-deals`
     * @param  Closure(Contact, User): (array<string, mixed>|null)  $props  Null leaves the panel out for this contact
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
