<?php

namespace App\Modules\Assistant\Data;

use App\Modules\Assistant\Enums\ActionKind;

/**
 * One route of the CRM that Claude may use: a page or button of the admin
 * panel, or of the everyday records such as contacts and invoices.
 */
final readonly class AdminAction
{
    /**
     * @param  string  $route  The route name, which is also the action's name, for example `platform.users.deactivate`
     * @param  string  $area  The heading it is listed under
     * @param  string  $description  One sentence for Claude
     * @param  array<string, string>  $fields  What each field takes, for routes that have no Form Request; otherwise what to add to its rules
     * @param  list<string>  $permissions  Offered to people with any of these, for routes without a `can:` middleware. It only shortens the list; the route decides
     */
    public function __construct(
        public string $route,
        public ActionKind $kind,
        public string $area,
        public string $description,
        public array $fields = [],
        public array $permissions = [],
    ) {}
}
