<?php

use App\Modules\Accounting\Providers\AccountingServiceProvider;
use App\Modules\Activities\Providers\ActivitiesServiceProvider;
use App\Modules\Ai\Providers\AiServiceProvider;
use App\Modules\Assistant\Providers\AssistantServiceProvider;
use App\Modules\Automation\Providers\AutomationServiceProvider;
use App\Modules\Billing\Providers\BillingServiceProvider;
use App\Modules\Catalogue\Providers\CatalogueServiceProvider;
use App\Modules\Communications\Providers\CommunicationsServiceProvider;
use App\Modules\Contacts\Providers\ContactsServiceProvider;
use App\Modules\Integrations\Providers\IntegrationsServiceProvider;
use App\Modules\Leads\Providers\LeadsServiceProvider;
use App\Modules\Notifications\Providers\NotificationsServiceProvider;
use App\Modules\Payments\Providers\PaymentsServiceProvider;
use App\Modules\Pipelines\Providers\PipelinesServiceProvider;
use App\Modules\Platform\Providers\PlatformServiceProvider;
use App\Modules\Portal\Providers\PortalServiceProvider;
use App\Modules\Quotes\Providers\QuotesServiceProvider;
use App\Modules\Reporting\Providers\ReportingServiceProvider;
use App\Modules\Scheduling\Providers\SchedulingServiceProvider;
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
    ContactsServiceProvider::class,
    ActivitiesServiceProvider::class,
    CatalogueServiceProvider::class,
    CommunicationsServiceProvider::class,
    PipelinesServiceProvider::class,
    LeadsServiceProvider::class,
    QuotesServiceProvider::class,
    SchedulingServiceProvider::class,
    BillingServiceProvider::class,
    PaymentsServiceProvider::class,
    AccountingServiceProvider::class,
    ReportingServiceProvider::class,
    PortalServiceProvider::class,
    AiServiceProvider::class,
    AssistantServiceProvider::class,
];
