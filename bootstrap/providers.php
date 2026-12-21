<?php

use App\Modules\Automation\Providers\AutomationServiceProvider;
use App\Modules\Integrations\Providers\IntegrationsServiceProvider;
use App\Modules\Notifications\Providers\NotificationsServiceProvider;
use App\Modules\Platform\Providers\PlatformServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,

    /*
     * Module providers (ADR-0005 section 2). Platform is always first;
     * every other module follows in dependency order (DES-0001).
     */
    PlatformServiceProvider::class,
    NotificationsServiceProvider::class,
    AutomationServiceProvider::class,
    IntegrationsServiceProvider::class,
];
