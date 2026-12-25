<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Enums\NavigationArea;
use Closure;

/**
 * One menu entry a module registers with `Contracts\NavigationRegistry`
 * (DES-0002 "Navigation registry").
 *
 * The item is shown only while its module is enabled and, when it names a
 * permission, only to users who pass that check.
 */
final readonly class NavigationItem
{
    /**
     * @param  string  $key  Unique, `<module-key>.<name>`, for example `pipelines.board`
     * @param  string|Closure(): string  $label  Display text; a closure when it comes from a setting, read for each request
     * @param  string  $route  Route name; the URL is built on the server with `route()`
     * @param  string  $icon  Lucide icon name from the frontend icon map; unknown names fall back to a default icon
     * @param  string  $module  The owning module key; the item is hidden while the module is disabled
     * @param  string|null  $permission  The ability required; null for any signed-in user
     * @param  NavigationArea  $area  The menu the item belongs to
     * @param  string|null  $group  The heading the item is listed under in its menu; null for the ungrouped first section
     * @param  int  $order  Sort order inside the area (lower first); items with the same order sort by label
     */
    public function __construct(
        public string $key,
        public string|Closure $label,
        public string $route,
        public string $icon,
        public string $module,
        public ?string $permission = null,
        public NavigationArea $area = NavigationArea::Main,
        public ?string $group = null,
        public int $order = 100,
    ) {}

    public function displayLabel(): string
    {
        return is_string($this->label) ? $this->label : ($this->label)();
    }
}
