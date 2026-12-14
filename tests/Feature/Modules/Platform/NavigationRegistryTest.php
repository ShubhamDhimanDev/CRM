<?php

use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Data\NavigationItem;

it('refuses an item key that does not start with its module key', function () {
    app(NavigationRegistry::class)->add(new NavigationItem(key: 'reports.sales', label: 'Sales', route: 'dashboard', icon: 'chart-bar', module: 'ledger'));
})->throws(InvalidArgumentException::class, 'Navigation item [reports.sales] must be named `<module-key>.<name>` with its module key [ledger].');

it('refuses an item key that is already registered', function () {
    app(NavigationRegistry::class)->add(new NavigationItem(key: 'platform.dashboard', label: 'Home', route: 'dashboard', icon: 'house', module: 'platform'));
})->throws(InvalidArgumentException::class, 'Navigation item [platform.dashboard] is already registered.');
