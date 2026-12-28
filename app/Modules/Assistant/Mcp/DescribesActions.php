<?php

namespace App\Modules\Assistant\Mcp;

use App\Modules\Assistant\Data\AdminAction;
use App\Modules\Assistant\Enums\ActionKind;

/**
 * Short ways to write the actions of a list such as `RecordActions`.
 */
trait DescribesActions
{
    /**
     * @param  array<string, string>  $fields
     * @param  list<string>  $permissions
     */
    private static function read(string $route, string $area, string $description, array $fields = [], array $permissions = []): AdminAction
    {
        return new AdminAction($route, ActionKind::Read, $area, $description, $fields, $permissions);
    }

    /**
     * @param  array<string, string>  $fields
     * @param  list<string>  $permissions
     */
    private static function change(string $route, string $area, string $description, array $fields = [], array $permissions = []): AdminAction
    {
        return new AdminAction($route, ActionKind::Change, $area, $description, $fields, $permissions);
    }

    /**
     * @param  array<string, string>  $fields
     * @param  list<string>  $permissions
     */
    private static function sensitive(string $route, string $area, string $description, array $fields = [], array $permissions = []): AdminAction
    {
        return new AdminAction($route, ActionKind::Sensitive, $area, $description, $fields, $permissions);
    }
}
