<?php

namespace App\Modules\Assistant\Data;

use App\Modules\Assistant\Enums\ActionKind;

/**
 * One route of the admin panel that Claude may use.
 */
final readonly class AdminAction
{
    /**
     * @param  string  $route  The route name, which is also the action's name, for example `platform.users.deactivate`
     * @param  string  $area  The heading it is listed under
     * @param  string  $description  One sentence for Claude
     * @param  array<string, string>  $fields  What each field takes, for routes that have no Form Request; other fields are read from its rules
     */
    public function __construct(
        public string $route,
        public ActionKind $kind,
        public string $area,
        public string $description,
        public array $fields = [],
    ) {}
}
