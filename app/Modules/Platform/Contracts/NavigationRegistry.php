<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\NavigationTree;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\NavigationArea;
use Illuminate\Contracts\Routing\UrlGenerator;
use InvalidArgumentException;

/**
 * The menu items every module registers (DES-0002 "Navigation registry",
 * ADR-0009 section 5).
 *
 * Bound as a singleton by Platform; modules and extensions add their items
 * from their service provider's `boot()`. Items live in memory per process.
 * `forUser()` builds the menus per request from the registered items, the
 * enabled modules and the user's permission checks (spatie's cached map),
 * without queries of its own.
 *
 * The admin menu (TASK-0021) joins the admin-area items with the settings
 * sections the user may open (`SettingsSectionRegistry`), grouped under the
 * `AdminGroup` headings.
 *
 * @phpstan-import-type Link from NavigationTree
 * @phpstan-import-type Group from NavigationTree
 *
 * @phpstan-type AdminLink array{key: string, label: string, href: string, confirmsPassword: bool}
 * @phpstan-type AdminMenuGroup array{key: string, label: string, items: list<AdminLink>}
 */
final class NavigationRegistry
{
    /**
     * Items keyed by item key, in registration order.
     *
     * @var array<string, NavigationItem>
     */
    private array $items = [];

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly UrlGenerator $url,
        private readonly SettingsSectionRegistry $sections,
        private readonly RecordVisibility $visibility,
    ) {}

    /**
     * Registers one or more items.
     *
     * @throws InvalidArgumentException when a key is taken or does not start with its module key
     */
    public function add(NavigationItem ...$items): void
    {
        foreach ($items as $item) {
            if (! str_starts_with($item->key, $item->module.'.') || $item->key === $item->module.'.') {
                throw new InvalidArgumentException("Navigation item [{$item->key}] must be named `<module-key>.<name>` with its module key [{$item->module}].");
            }

            if (array_key_exists($item->key, $this->items)) {
                throw new InvalidArgumentException("Navigation item [{$item->key}] is already registered.");
            }

            $this->items[$item->key] = $item;
        }
    }

    /**
     * Every registered item keyed by item key, in registration order.
     *
     * @return array<string, NavigationItem>
     */
    public function all(): array
    {
        return $this->items;
    }

    /**
     * The menus this user may see: items of enabled modules whose permission
     * the user passes, sorted by order then label, main items grouped by
     * their group in the order the groups first appear.
     */
    public function forUser(User $user): NavigationTree
    {
        $visible = array_filter($this->items, fn (NavigationItem $item): bool => $this->modules->isEnabled($item->module)
            && ($item->permission === null || $this->visibility->permits($user, $item->permission)));

        usort($visible, fn (NavigationItem $a, NavigationItem $b): int => [$a->order, $a->displayLabel()] <=> [$b->order, $b->displayLabel()]);

        /** @var array<string, Group> $groups */
        $groups = [];
        $userLinks = [];
        $hasAdmin = false;

        foreach ($visible as $item) {
            if ($item->area === NavigationArea::Admin) {
                $hasAdmin = true;
            } elseif ($item->area === NavigationArea::User) {
                $userLinks[] = $this->link($item);
            } else {
                $groups[$item->group ?? ''] ??= ['label' => $item->group, 'items' => []];
                $groups[$item->group ?? '']['items'][] = $this->link($item);
            }
        }

        $hasAdmin = $hasAdmin || $this->sections->forUser($user) !== [];

        return new NavigationTree(main: array_values($groups), user: $userLinks, hasAdmin: $hasAdmin);
    }

    /**
     * The admin menu this user may see: settings sections and admin-area
     * items, grouped by admin group in `AdminGroup` order, each group sorted
     * by order then label. An admin item whose group is not an `AdminGroup`
     * value is listed under `general`. Empty groups are left out. A link
     * whose page asks for the password again says so (`confirmsPassword`),
     * so the menu does not prefetch it.
     *
     * @return list<AdminMenuGroup>
     */
    public function adminForUser(User $user): array
    {
        /** @var array<string, list<array{order: int, link: AdminLink}>> $entries */
        $entries = [];

        foreach ($this->sections->forUser($user) as $section) {
            $entries[$section->group->value][] = ['order' => $section->order, 'link' => $this->sectionLink($section)];
        }

        foreach ($this->items as $item) {
            if ($item->area !== NavigationArea::Admin
                || ! $this->modules->isEnabled($item->module)
                || ($item->permission !== null && ! $this->visibility->permits($user, $item->permission))) {
                continue;
            }

            $group = AdminGroup::tryFrom($item->group ?? '') ?? AdminGroup::General;
            $entries[$group->value][] = ['order' => $item->order, 'link' => [
                'key' => $item->key,
                'label' => $item->displayLabel(),
                'href' => $this->url->route($item->route, absolute: false),
                'confirmsPassword' => false,
            ]];
        }

        $menu = [];

        foreach (AdminGroup::cases() as $group) {
            $groupEntries = $entries[$group->value] ?? [];

            if ($groupEntries === []) {
                continue;
            }

            usort($groupEntries, fn (array $a, array $b): int => [$a['order'], $a['link']['label']] <=> [$b['order'], $b['link']['label']]);

            $menu[] = [
                'key' => $group->value,
                'label' => $group->label(),
                'items' => array_map(fn (array $entry): array => $entry['link'], $groupEntries),
            ];
        }

        return $menu;
    }

    /**
     * @return AdminLink
     */
    private function sectionLink(SettingsSection $section): array
    {
        return [
            'key' => $section->key,
            'label' => $section->label,
            'href' => $section->settingsClass === null && $section->route !== null
                ? $this->url->route($section->route, absolute: false)
                : $this->url->route('admin.settings.edit', $section->routeParameters(), false),
            'confirmsPassword' => $section->confirmsPassword,
        ];
    }

    /**
     * @return Link
     */
    private function link(NavigationItem $item): array
    {
        return [
            'key' => $item->key,
            'label' => $item->displayLabel(),
            'href' => $this->url->route($item->route, absolute: false),
            'icon' => $item->icon,
        ];
    }
}
