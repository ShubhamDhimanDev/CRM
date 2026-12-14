<?php

namespace App\Modules\Platform\Enums;

/**
 * Where a navigation item is shown (DES-0002 "Navigation registry").
 */
enum NavigationArea: string
{
    /**
     * The main menu (sidebar or header).
     */
    case Main = 'main';

    /**
     * The user menu.
     */
    case User = 'user';

    /**
     * The admin panel menu (TASK-0021); the shared navigation only says
     * whether the user has any admin item.
     */
    case Admin = 'admin';
}
