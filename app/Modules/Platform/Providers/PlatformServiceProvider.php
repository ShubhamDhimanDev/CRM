<?php

namespace App\Modules\Platform\Providers;

use App\Models\User;
use App\Modules\Platform\Access\IndexedPermissionRegistrar;
use App\Modules\Platform\Actions\UpdateNumberSequence;
use App\Modules\Platform\Console\Commands\BackupCommand;
use App\Modules\Platform\Console\Commands\InstallCommand;
use App\Modules\Platform\Console\Commands\PruneExportsCommand;
use App\Modules\Platform\Console\Commands\PruneImportsCommand;
use App\Modules\Platform\Console\Commands\ResetTwoFactorCommand;
use App\Modules\Platform\Console\Commands\RestoreCommand;
use App\Modules\Platform\Console\Commands\SyncPermissionsCommand;
use App\Modules\Platform\Console\Commands\UpgradeCommand;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\CustomFieldTypeRegistry;
use App\Modules\Platform\Contracts\CustomFieldTypes\BooleanType;
use App\Modules\Platform\Contracts\CustomFieldTypes\DateType;
use App\Modules\Platform\Contracts\CustomFieldTypes\MultiSelectType;
use App\Modules\Platform\Contracts\CustomFieldTypes\NumberType;
use App\Modules\Platform\Contracts\CustomFieldTypes\SelectType;
use App\Modules\Platform\Contracts\CustomFieldTypes\TextType;
use App\Modules\Platform\Contracts\DashboardRegistry;
use App\Modules\Platform\Contracts\DocumentRegistry;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\NumberSequenceRegistry;
use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\PublicLinkRegistry;
use App\Modules\Platform\Contracts\RecordTraceErasers;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\SearchProviderRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Contracts\UpgradeStepRegistry;
use App\Modules\Platform\Data\BrandTheme;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\DocumentSettings;
use App\Modules\Platform\Data\Settings\EmailSettings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Database\PackSeeders\CustomFieldsSeeder;
use App\Modules\Platform\Database\PackSeeders\ModulesSeeder;
use App\Modules\Platform\Database\PackSeeders\RolesSeeder;
use App\Modules\Platform\Database\PackSeeders\SavedViewsSeeder;
use App\Modules\Platform\Database\PackSeeders\SequencesSeeder;
use App\Modules\Platform\Database\PackSeeders\SettingsSeeder;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DateFormat;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use App\Modules\Platform\Enums\PaperSize;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Enums\TaxRounding;
use App\Modules\Platform\Enums\TimeFormat;
use App\Modules\Platform\Http\Controllers\Admin\NumberingController;
use App\Modules\Platform\Http\Middleware\ApplyBrandConfig;
use App\Modules\Platform\Http\Middleware\CaptureRequestContext;
use App\Modules\Platform\Http\Middleware\EnsureModuleEnabled;
use App\Modules\Platform\Http\Middleware\EnsureTwoFactorIsSetUp;
use App\Modules\Platform\Http\Middleware\EnsureUserIsActive;
use App\Modules\Platform\Http\Middleware\OpenPublicLink;
use App\Modules\Platform\Http\Middleware\ShareAdminNavigation;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\CustomFieldMultiValue;
use App\Modules\Platform\Models\CustomFieldValue;
use App\Modules\Platform\Models\ExportRun;
use App\Modules\Platform\Models\ImportRun;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\NumberSequence;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\SavedView;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Models\Tag;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\PlatformModule;
use App\Modules\Platform\Policies\PermissionGate;
use App\Modules\Platform\Queries\Backups;
use App\Modules\Platform\Queries\CustomFieldDefinitions;
use App\Modules\Platform\Queries\IntlMoneyFormatter;
use App\Modules\Platform\Queries\RecordVisibilityResolver;
use App\Modules\Platform\Queries\SettingsReader;
use App\Modules\Platform\Queries\TeamTree;
use DateTimeZone;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

class PlatformServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->registerSettings();
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(NavigationRegistry::class);
        $this->app->singleton(DashboardRegistry::class);
        $this->registerVisibility();
        $this->app->singleton(SettingsSectionRegistry::class);
        $this->app->singleton(NumberSequenceRegistry::class);
        $this->app->singleton(DocumentRegistry::class);
        $this->app->singleton(PublicLinkRegistry::class);
        $this->app->singleton(RecordTraceErasers::class);
        $this->registerCustomFields();
        $this->registerInstall();
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        // Here and not in register(): spatie binds its own while it boots.
        $this->app->singleton(PermissionRegistrar::class, IndexedPermissionRegistrar::class);

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        $this->callAfterResolving(HttpKernel::class, function (HttpKernel $kernel): void {
            if ($kernel instanceof Kernel) {
                $kernel->appendMiddlewareToGroup('web', CaptureRequestContext::class);
                $kernel->appendMiddlewareToGroup('web', EnsureUserIsActive::class);
                $kernel->appendMiddlewareToGroup('web', EnsureTwoFactorIsSetUp::class);
                $kernel->prependMiddlewareToGroup('web', ApplyBrandConfig::class);
                // A page of a disabled module answers 404, never 403, whatever order the route lists them in.
                $kernel->addToMiddlewarePriorityBefore(Authorize::class, EnsureModuleEnabled::class);
            }
        });

        Relation::morphMap([
            'platform.setting' => Setting::class,
        ]);

        $this->bootAuthorization();
        $this->bootModules();
        $this->bootCustomFields();
        $this->bootImportsAndExports();
        $this->bootDocuments();
        $this->bootInstall();

        $this->app->booted($this->assertRegistrationsFit(...));

        if ($this->app->runningInConsole()) {
            $this->registerDevProcesses();
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('queue:prune-failed --hours=720')->daily()->onOneServer();
            $schedule->command('platform:prune-exports')->dailyAt('03:00')->onOneServer();
            $schedule->command('platform:prune-imports')->dailyAt('03:00')->onOneServer();
            $this->scheduleBackups($schedule);
        });
    }

    /**
     * The daily backup and the ones asked for on the backups page (TASK-0200),
     * in the background: they may take longer than the minute the other
     * scheduled tasks wait for.
     */
    private function scheduleBackups(Schedule $schedule): void
    {
        $backups = $this->app->make(Backups::class);
        $dailyTime = $backups->dailyTime();

        if ($dailyTime !== null) {
            $schedule->command('crm:backup --reason=daily')->dailyAt($dailyTime)->when($backups->isSupported(...))->onOneServer()->runInBackground();
        }

        $schedule->command('crm:backup --reason=manual')->everyMinute()->when($backups->isRequested(...))->runInBackground();
    }

    /**
     * Stops a mistake in a module's or extension's registrations that would
     * otherwise stay unseen. Runs once every provider has booted, when the
     * morph map and the registries are complete.
     *
     * @throws LogicException
     */
    private function assertRegistrationsFit(): void
    {
        $this->app->make(RecordTypeRegistry::class)->assertAliasesMatchModels();

        $modules = $this->app->make(ModuleRegistry::class);

        foreach ($this->app->make(PermissionRegistry::class)->all() as $permission) {
            // Without its module, switching that module off could not refuse the permission.
            if (! $modules->has($permission->module())) {
                throw new LogicException("Permission [{$permission->name}] belongs to module [{$permission->module()}], which is not registered.");
            }
        }
    }

    /**
     * Install, upgrade and packs (DES-0006, TASK-0027): the pack folders, the
     * section seeders and the upgrade steps live per process.
     */
    private function registerInstall(): void
    {
        $this->app->singleton(PackRegistry::class);
        $this->app->singleton(PackSectionRegistry::class);
        $this->app->singleton(UpgradeStepRegistry::class);
    }

    /**
     * Platform's pack sections (DES-0006 "Sections, owners and when they are
     * built") and the settings groups packs may set; other modules register
     * theirs the same way when they are built. Plus the install and upgrade
     * commands.
     */
    private function bootInstall(): void
    {
        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->register(RolesSeeder::class, ModulesSeeder::class, SettingsSeeder::class, CustomFieldsSeeder::class, SavedViewsSeeder::class, SequencesSeeder::class);
            $sections->registerSettingsGroups(
                BrandSettings::class,
                BusinessSettings::class,
                RegionalSettings::class,
                EmailSettings::class,
                TaxSettings::class,
                PaymentTermsSettings::class,
                DocumentSettings::class,
            );
        });

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, UpgradeCommand::class, BackupCommand::class, RestoreCommand::class]);
        }
    }

    /**
     * The settings reader is scoped, so values are memoised per request and
     * per queued job (DES-0002 S4). Modules register their money stores in
     * the money value registry for the settings locks (P9). `APP_NAME` is
     * kept aside before `ApplyBrandConfig` replaces `app.name`: it is only
     * the brand fallback.
     */
    private function registerSettings(): void
    {
        $this->app->scoped(Settings::class, SettingsReader::class);
        $this->app->bind(MoneyFormatter::class, IntlMoneyFormatter::class);
        $this->app->singleton(MoneyValueRegistry::class);

        config([BrandSettings::FALLBACK_NAME_CONFIG_KEY => config('app.name')]);
    }

    /**
     * Custom fields (DES-0005, TASK-0028): the record type and field type
     * registries live per process; the definitions reader is scoped, so
     * definitions are memoised per request and per queued job.
     */
    private function registerCustomFields(): void
    {
        $this->app->singleton(RecordTypeRegistry::class);
        $this->app->singleton(ListRegistry::class);
        $this->app->singleton(SearchProviderRegistry::class);
        $this->app->singleton(ImporterRegistry::class);
        $this->app->singleton(CustomFieldTypeRegistry::class);
        $this->app->scoped(CustomFields::class, CustomFieldDefinitions::class);
    }

    /**
     * The morph aliases of saved views (DES-0005 "Saved views") and of the
     * CSV import and export runs (DES-0007 "Import and export runs"); the
     * list registry and the importers are bound with the other registries.
     */
    private function bootImportsAndExports(): void
    {
        Relation::enforceMorphMap([
            SavedView::ALIAS => SavedView::class,
            ImportRun::ALIAS => ImportRun::class,
            ExportRun::ALIAS => ExportRun::class,
        ]);
    }

    /**
     * The morph aliases of the number sequences and of the public links to
     * documents (DES-0009), and the route middleware and rate limiter of
     * every address under `/p/{token}`.
     */
    private function bootDocuments(): void
    {
        Relation::enforceMorphMap([
            NumberSequence::ALIAS => NumberSequence::class,
            PublicLink::ALIAS => PublicLink::class,
        ]);

        $this->app->make(Router::class)->aliasMiddleware(OpenPublicLink::ALIAS, OpenPublicLink::class);
        RateLimiter::for('public-links', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->ip()));
    }

    /**
     * The custom field and tag models' morph aliases (DES-0003 A9) and the six core
     * field types (DES-0005 C6); packs and extensions add types the same way.
     */
    private function bootCustomFields(): void
    {
        Relation::morphMap([
            'platform.custom_field' => CustomField::class,
            'platform.custom_field_value' => CustomFieldValue::class,
            'platform.custom_field_multi_value' => CustomFieldMultiValue::class,
            'platform.tag' => Tag::class,
        ]);

        $this->callAfterResolving(CustomFieldTypeRegistry::class, function (CustomFieldTypeRegistry $types): void {
            $types->register(new TextType, new NumberType, new DateType, new SelectType, new MultiSelectType, new BooleanType);
        });
    }

    /**
     * Record visibility (DES-0003 "Record visibility", TASK-0019): the team
     * tree and the visibility service are scoped, so the visible team ids are
     * read once per request and per queued job.
     */
    private function registerVisibility(): void
    {
        $this->app->scoped(TeamTree::class);
        $this->app->scoped(RecordVisibility::class, RecordVisibilityResolver::class);
    }

    /**
     * Roles and permissions (DES-0003, TASK-0017): the enforced morph map with
     * the aliases of the users, roles, permissions, teams and invitations
     * (A9), Platform's permission declarations, the `invitations` rate
     * limiter of the acceptance page (TASK-0020), the one `Gate::before`
     * rule (A1) and the sync command. `enforceMorphMap` merges, so other aliases registered by any
     * provider are kept.
     */
    private function bootAuthorization(): void
    {
        Relation::enforceMorphMap([
            'platform.user' => User::class,
            'platform.role' => Role::class,
            'platform.permission' => Permission::class,
            'platform.team' => Team::class,
            'platform.invitation' => Invitation::class,
        ]);

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->platformPermissions());
        });

        RateLimiter::for('invitations', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));

        Gate::before(fn (?User $user, string $ability, array $arguments = []): ?bool => $this->app->make(PermissionGate::class)->before($user, $ability, $arguments));

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPermissionsCommand::class, ResetTwoFactorCommand::class, PruneExportsCommand::class, PruneImportsCommand::class]);
        }
    }

    /**
     * Modules (ADR-0009 section 5, DES-0002 "Registries", TASK-0018): Platform's
     * own definition and navigation items, and the `module:<key>` route
     * middleware alias every module route group uses.
     */
    private function bootModules(): void
    {
        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(PlatformModule::class);
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(
                new NavigationItem(key: 'platform.dashboard', label: 'Dashboard', route: 'dashboard', icon: 'layout-grid', module: PlatformModule::key(), order: 0),
                new NavigationItem(key: 'platform.settings', label: 'Settings', route: 'profile.edit', icon: 'settings', module: PlatformModule::key(), area: NavigationArea::User),
                new NavigationItem(key: 'platform.modules', label: 'Modules', route: 'platform.modules.index', icon: 'blocks', module: PlatformModule::key(), permission: 'platform.module.update', area: NavigationArea::Admin, group: AdminGroup::Modules->value),
                new NavigationItem(key: 'platform.users', label: 'Users', route: 'platform.users.index', icon: 'users', module: PlatformModule::key(), permission: 'platform.user.view', area: NavigationArea::Admin, group: AdminGroup::Access->value, order: 10),
                new NavigationItem(key: 'platform.teams', label: 'Teams', route: 'platform.teams.index', icon: 'users', module: PlatformModule::key(), permission: 'platform.team.view', area: NavigationArea::Admin, group: AdminGroup::Access->value, order: 20),
                new NavigationItem(key: 'platform.roles', label: 'Roles', route: 'platform.roles.index', icon: 'shield', module: PlatformModule::key(), permission: 'platform.role.view', area: NavigationArea::Admin, group: AdminGroup::Access->value, order: 30),
                new NavigationItem(key: 'platform.custom_fields', label: 'Custom fields', route: 'platform.custom_fields.index', icon: 'text-cursor-input', module: PlatformModule::key(), permission: 'platform.custom_field.update', area: NavigationArea::Admin, group: AdminGroup::General->value, order: 100),
                new NavigationItem(key: 'platform.audit_log', label: 'Audit log', route: 'platform.audit_logs.index', icon: 'history', module: PlatformModule::key(), permission: 'platform.audit.view', area: NavigationArea::Admin, group: AdminGroup::System->value),
                new NavigationItem(key: 'platform.backups', label: 'Backups', route: 'platform.backups.index', icon: 'database-backup', module: PlatformModule::key(), permission: 'platform.backup.manage', area: NavigationArea::Admin, group: AdminGroup::System->value, order: 10),
            );
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(...$this->platformSettingsSections());
        });

        $this->app->make(Router::class)->aliasMiddleware(EnsureModuleEnabled::ALIAS, EnsureModuleEnabled::class);
        $this->app->make(Router::class)->aliasMiddleware(ShareAdminNavigation::ALIAS, ShareAdminNavigation::class);
    }

    /**
     * Platform's admin settings sections (DES-0002 "Admin panel" and
     * amendment 2026-12-14 "Admin sections"). Numbering is table-backed and
     * comes in M2 (P6). The brand page edits the name and colours; the image
     * paths are written only by the brand image upload (TASK-0022).
     *
     * @return list<SettingsSection>
     */
    private function platformSettingsSections(): array
    {
        $module = PlatformModule::key();
        $moneyValuesStored = fn (MoneyValueRegistry $money): array => ['moneyValuesStored' => $money->anyStored()];

        return [
            new SettingsSection(
                key: BrandSettings::group(), module: $module, label: 'Brand', group: AdminGroup::General, order: 10,
                page: 'platform/admin/settings/brand', permission: 'platform.settings.update', settingsClass: BrandSettings::class,
                description: 'The name, logo and colours shown across the app and on documents.',
                fields: ['display_name', 'primary_colour', 'primary_colour_dark', 'accent_colour'],
                props: fn (): array => ['fallbackName' => BrandSettings::fromArray([])->name()],
                afterSave: fn (BrandSettings $saved): ?array => $this->brandContrastToast($saved),
            ),
            new SettingsSection(
                key: BusinessSettings::group(), module: $module, label: 'Business details', group: AdminGroup::General, order: 20,
                page: 'platform/admin/settings/business', permission: 'platform.settings.update', settingsClass: BusinessSettings::class,
                description: 'Legal name, address, contact details and the business identifiers printed on documents.',
            ),
            new SettingsSection(
                key: RegionalSettings::group(), module: $module, label: 'Locale and formats', group: AdminGroup::General, order: 30,
                page: 'platform/admin/settings/regional', permission: 'platform.settings.update', settingsClass: RegionalSettings::class,
                description: 'Language, time zone, currency and how dates and times are written.',
                props: fn (MoneyValueRegistry $money): array => [
                    ...$moneyValuesStored($money),
                    'options' => [
                        'locales' => RegionalSettings::supportedLocales(),
                        'timezones' => DateTimeZone::listIdentifiers(),
                        'currencies' => Currency::codes(),
                        'dateFormats' => array_map(fn (DateFormat $format): string => $format->value, DateFormat::cases()),
                        'timeFormats' => array_map(fn (TimeFormat $format): string => $format->value, TimeFormat::cases()),
                    ],
                ],
            ),
            new SettingsSection(
                key: EmailSettings::group(), module: $module, label: 'Email', group: AdminGroup::General, order: 40,
                page: 'platform/admin/settings/email', permission: 'platform.settings.update', settingsClass: EmailSettings::class,
                description: 'How outgoing email presents itself to your customers.',
                props: fn (Settings $settings): array => ['brandName' => $settings->get(BrandSettings::class)->name()],
            ),
            new SettingsSection(
                key: DocumentSettings::group(), module: $module, label: 'Documents', group: AdminGroup::General, order: 50,
                page: 'platform/admin/settings/documents', permission: 'platform.settings.update', settingsClass: DocumentSettings::class,
                description: 'The paper size and the footer of quotes, invoices and other PDF documents.',
                props: fn (Settings $settings): array => [
                    'paperSizes' => array_map(fn (PaperSize $size): array => ['value' => $size->value, 'label' => $size->label()], PaperSize::cases()),
                    'usualPaperSize' => (new DocumentSettings(null, null))
                        ->paperSize($settings->get(RegionalSettings::class), $settings->get(BusinessSettings::class))
                        ->label(),
                ],
            ),
            new SettingsSection(
                key: TaxSettings::group(), module: $module, label: 'Tax', group: AdminGroup::Commerce, order: 10,
                page: 'platform/admin/settings/tax', permission: 'platform.commerce_settings.update', settingsClass: TaxSettings::class,
                description: 'The tax name, the tax rates and how prices and rounding work.',
                props: fn (MoneyValueRegistry $money): array => [
                    ...$moneyValuesStored($money),
                    'roundingOptions' => array_map(fn (TaxRounding $rounding): string => $rounding->value, TaxRounding::cases()),
                ],
            ),
            new SettingsSection(
                key: NumberingController::SECTION, module: $module, label: 'Numbering', group: AdminGroup::Commerce, order: 20,
                page: 'platform/admin/numbering', permission: UpdateNumberSequence::PERMISSION, route: 'platform.numbering.index',
                description: 'What the numbers of your quotes, invoices and other documents look like.',
            ),
            new SettingsSection(
                key: PaymentTermsSettings::group(), module: $module, label: 'Payment terms', group: AdminGroup::Commerce, order: 30,
                page: 'platform/admin/settings/payment-terms', permission: 'platform.commerce_settings.update', settingsClass: PaymentTermsSettings::class,
                description: 'When invoices fall due, the invoice wording and the bank details printed on invoices.',
                confirmsPassword: true,
            ),
        ];
    }

    /**
     * A warning toast after a brand save when a colour is hard to read as
     * text (TASK-0022 `BrandTheme::contrastWarnings()`); null when all pass.
     *
     * @return array{type: string, message: string}|null
     */
    private function brandContrastToast(BrandSettings $saved): ?array
    {
        $names = ['primary_colour' => 'primary colour', 'primary_colour_dark' => 'dark-mode primary colour'];
        $warnings = array_map(
            fn (array $warning): string => ($names[$warning['key']] ?? $warning['key']).' ('.$warning['ratio'].':1 on the '.$warning['theme'].' background)',
            (new BrandTheme($saved))->contrastWarnings(),
        );

        return $warnings === [] ? null : [
            'type' => 'warning',
            'message' => __('Brand settings saved, but some colours are hard to read as text: :colours.', ['colours' => implode(', ', $warnings)]),
        ];
    }

    /**
     * Platform's permissions (DES-0003 "Platform permissions (Phase 1)"); the
     * Admin role gets all of them by default.
     *
     * @return list<PermissionDefinition>
     */
    private function platformPermissions(): array
    {
        $permission = fn (string $name, string $label, string $description, string $group, bool $managesAccess = false): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: $group,
            defaultRoles: [DefaultRole::Admin->value],
            managesAccess: $managesAccess,
        );

        return [
            $permission('platform.settings.update', 'Edit settings', 'Change brand, business, regional, email and document settings.', 'Settings'),
            new PermissionDefinition(
                name: 'platform.commerce_settings.update',
                label: 'Edit commerce settings',
                description: 'Change tax rates, payment terms, bank details, numbering and what new quotes start with.',
                group: 'Settings',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ),
            $permission('platform.module.update', 'Switch modules', 'Turn optional modules on and off.', 'Modules'),
            $permission('platform.user.view', 'View users', 'See the users list and user details.', 'Users'),
            $permission('platform.user.invite', 'Invite users', 'Invite new users and resend or revoke invitations.', 'Users', managesAccess: true),
            $permission('platform.user.update', 'Manage users', 'Change users\' roles and teams, and deactivate or reactivate users.', 'Users', managesAccess: true),
            $permission('platform.role.view', 'View roles', 'See roles and the permission matrix.', 'Roles'),
            $permission('platform.role.update', 'Manage roles', 'Create, rename and delete roles and edit the permission matrix.', 'Roles', managesAccess: true),
            $permission('platform.team.view', 'View teams', 'See the team tree and team members.', 'Teams'),
            $permission('platform.team.update', 'Manage teams', 'Create, rename, move and archive teams.', 'Teams', managesAccess: true),
            $permission('platform.audit.view', 'View the audit log', 'Read the audit log of every change.', 'Audit log'),
            $permission('platform.backup.manage', 'Manage backups', 'See the backups and make one. They cannot be opened or downloaded.', 'Backups'),
            $permission('platform.custom_field.update', 'Manage custom fields', 'Create, change and archive custom fields.', 'Custom fields'),
            $permission('platform.tag.update', 'Manage tags', 'Rename, recolour and merge tags.', 'Tags'),
            new PermissionDefinition(
                name: 'platform.saved_view.share',
                label: 'Share list views',
                description: 'Create, change and delete the saved views everyone sees on a list.',
                group: 'Lists',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value],
            ),
        ];
    }

    /**
     * Make `composer run dev` (`php artisan dev`) run a worker for every named
     * queue in priority order and the scheduler, like a server does (TASK-0039).
     */
    private function registerDevProcesses(): void
    {
        DevCommands::artisan('queue:listen --queue='.QueueName::priorityList().' --tries=1 --timeout=0', 'queue');
        DevCommands::artisan('schedule:work', 'scheduler');
    }
}
