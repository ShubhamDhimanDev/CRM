<?php

namespace App\Modules\Platform\Data;

/**
 * The menus one user may see, built by `Contracts\NavigationRegistry::forUser()`
 * and shared with every signed-in Inertia page as `navigation` (DES-0002
 * "Branding delivery to the frontend").
 *
 * Holds only items the user may open: items of disabled modules and items
 * whose permission the user lacks are left out before the tree is built.
 * Admin items are not listed here (the admin panel shares its own menu,
 * TASK-0021); `hasAdmin` only says whether the user has any.
 *
 * `href` is a relative URL built from the item's route name.
 *
 * @phpstan-type Link array{key: string, label: string, href: string, icon: string}
 * @phpstan-type Group array{label: string|null, items: list<Link>}
 */
final readonly class NavigationTree
{
    /**
     * @param  list<Group>  $main  Main menu groups in display order
     * @param  list<Link>  $user  User menu links in display order
     */
    public function __construct(
        public array $main,
        public array $user,
        public bool $hasAdmin,
    ) {}

    /**
     * @return array{main: list<Group>, user: list<Link>, hasAdmin: bool}
     */
    public function toArray(): array
    {
        return [
            'main' => $this->main,
            'user' => $this->user,
            'hasAdmin' => $this->hasAdmin,
        ];
    }
}
