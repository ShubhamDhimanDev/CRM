<?php

/*
|--------------------------------------------------------------------------
| Platform routes
|--------------------------------------------------------------------------
|
| Loaded by PlatformServiceProvider inside the "web" middleware group.
| Add "auth"/"verified" groups here and name routes
| "platform.<resource>.<action>" (ADR-0005 section 2).
|
*/

use App\Modules\Platform\Http\Controllers\AcceptInvitationController;
use App\Modules\Platform\Http\Controllers\Admin\AdminHomeController;
use App\Modules\Platform\Http\Controllers\Admin\AuditLogController;
use App\Modules\Platform\Http\Controllers\Admin\BackupController;
use App\Modules\Platform\Http\Controllers\Admin\CustomFieldController;
use App\Modules\Platform\Http\Controllers\Admin\InvitationController;
use App\Modules\Platform\Http\Controllers\Admin\ModuleController;
use App\Modules\Platform\Http\Controllers\Admin\NumberingController;
use App\Modules\Platform\Http\Controllers\Admin\RoleController;
use App\Modules\Platform\Http\Controllers\Admin\SampleDocumentController;
use App\Modules\Platform\Http\Controllers\Admin\SettingsSectionController;
use App\Modules\Platform\Http\Controllers\Admin\TeamController;
use App\Modules\Platform\Http\Controllers\Admin\UserController;
use App\Modules\Platform\Http\Controllers\BrandImageController;
use App\Modules\Platform\Http\Controllers\DashboardController;
use App\Modules\Platform\Http\Controllers\ExportDownloadController;
use App\Modules\Platform\Http\Controllers\ImportController;
use App\Modules\Platform\Http\Controllers\PublicLinkController;
use App\Modules\Platform\Http\Controllers\QuickSearchController;
use App\Modules\Platform\Http\Controllers\SavedViewController;
use App\Modules\Platform\Http\Controllers\TagSuggestionController;
use App\Modules\Platform\Http\Controllers\WebManifestController;
use App\Modules\Platform\Http\Middleware\OpenPublicLink;
use App\Modules\Platform\Http\Middleware\ResolveSettingsSection;
use App\Modules\Platform\Http\Middleware\ShareAdminNavigation;
use Illuminate\Support\Facades\Route;

Route::get('dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

/*
| Admin panel (DES-0002 "Admin panel", TASK-0021). Every page needs its own
| permission; `/admin` sends the user to the first page they may open.
*/
Route::middleware(['auth', 'verified', ShareAdminNavigation::class])->prefix('admin')->group(function (): void {
    Route::get('/', AdminHomeController::class)->name('admin.index');

    Route::middleware('can:platform.module.update')->group(function (): void {
        Route::get('platform/modules', [ModuleController::class, 'index'])->name('platform.modules.index');
        Route::put('platform/modules/{module}', [ModuleController::class, 'update'])->name('platform.modules.update');
    });

    /*
    | Users, invitations and teams (DES-0003 "Users and invitations" and
    | "Teams and users"). The Actions re-check the delegation limits.
    */
    Route::get('platform/users', [UserController::class, 'index'])->middleware('can:platform.user.view')->name('platform.users.index');
    Route::get('platform/teams', [TeamController::class, 'index'])->middleware('can:platform.team.view')->name('platform.teams.index');

    Route::middleware('can:platform.team.update')->group(function (): void {
        Route::post('platform/teams', [TeamController::class, 'store'])->name('platform.teams.store');
        Route::put('platform/teams/{team}', [TeamController::class, 'update'])->name('platform.teams.update');
        Route::put('platform/teams/{team}/parent', [TeamController::class, 'move'])->name('platform.teams.move');
        Route::delete('platform/teams/{team}', [TeamController::class, 'destroy'])->name('platform.teams.destroy');
    });

    Route::middleware('can:platform.user.invite')->group(function (): void {
        Route::post('platform/invitations', [InvitationController::class, 'store'])->name('platform.invitations.store');
        Route::post('platform/invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('platform.invitations.resend');
        Route::delete('platform/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('platform.invitations.destroy');
    });

    Route::middleware('can:platform.user.update')->group(function (): void {
        Route::put('platform/users/{user}/roles', [UserController::class, 'updateRoles'])->name('platform.users.roles.update');
        Route::put('platform/users/{user}/teams', [UserController::class, 'updateTeams'])->name('platform.users.teams.update');
        Route::post('platform/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('platform.users.deactivate');
        Route::post('platform/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('platform.users.reactivate');
    });

    /*
    | Roles and the permission matrix (DES-0003 "Roles", TASK-0023), and the
    | read-only audit log viewer (TASK-0026).
    */
    Route::get('platform/roles', [RoleController::class, 'index'])->middleware('can:platform.role.view')->name('platform.roles.index');
    Route::get('platform/audit-log', [AuditLogController::class, 'index'])->middleware('can:platform.audit.view')->name('platform.audit_logs.index');

    /*
    | Backups (TASK-0200): seen and asked for here, never downloaded.
    */
    Route::middleware('can:platform.backup.manage')->group(function (): void {
        Route::get('platform/backups', [BackupController::class, 'index'])->name('platform.backups.index');
        Route::post('platform/backups', [BackupController::class, 'store'])->middleware('throttle:5,1,backup')->name('platform.backups.store');
        Route::put('platform/backups', [BackupController::class, 'update'])->name('platform.backups.update');
    });

    Route::middleware('can:platform.role.update')->group(function (): void {
        Route::post('platform/roles', [RoleController::class, 'store'])->name('platform.roles.store');
        Route::put('platform/roles/{role}', [RoleController::class, 'update'])->name('platform.roles.update');
        Route::put('platform/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->name('platform.roles.permissions.update');
        Route::put('platform/roles/{role}/two-factor', [RoleController::class, 'updateTwoFactor'])->name('platform.roles.two_factor.update');
        Route::delete('platform/roles/{role}', [RoleController::class, 'destroy'])->name('platform.roles.destroy');
    });

    /*
    | Custom fields per record type (DES-0005, TASK-0030). Fields are
    | archived, never deleted.
    */
    Route::middleware('can:platform.custom_field.update')->group(function (): void {
        Route::get('platform/custom-fields/{entity?}', [CustomFieldController::class, 'index'])->name('platform.custom_fields.index');
        Route::post('platform/custom-fields/{entity}', [CustomFieldController::class, 'store'])->name('platform.custom_fields.store');
        Route::put('platform/custom-fields/{entity}/order', [CustomFieldController::class, 'reorder'])->name('platform.custom_fields.reorder');
        Route::put('platform/custom-fields/{customField}', [CustomFieldController::class, 'update'])->name('platform.custom_fields.update');
        Route::post('platform/custom-fields/{customField}/archive', [CustomFieldController::class, 'archive'])->name('platform.custom_fields.archive');
        Route::post('platform/custom-fields/{customField}/restore', [CustomFieldController::class, 'restore'])->name('platform.custom_fields.restore');
    });

    /*
    | Settings pages that are more than a settings group (DES-0002 P6,
    | TASK-0113): the document numbers, and a sample PDF.
    */
    Route::middleware('can:platform.commerce_settings.update')->group(function (): void {
        Route::get('platform/numbering', [NumberingController::class, 'index'])->name('platform.numbering.index');
        Route::put('platform/numbering/{sequence}', [NumberingController::class, 'update'])->name('platform.numbering.update');
    });

    Route::get('platform/settings/documents/sample', SampleDocumentController::class)
        ->middleware('can:platform.settings.update')
        ->name('platform.documents.sample');

    Route::middleware(ResolveSettingsSection::class)->group(function (): void {
        Route::get('{module}/settings/{section}', [SettingsSectionController::class, 'edit'])->name('admin.settings.edit');
        Route::put('{module}/settings/{section}', [SettingsSectionController::class, 'update'])->name('admin.settings.update');
    });
});

/*
| Brand logo and icon uploads for the brand settings section (DES-0002
| "Images", TASK-0022); the controller authorises `platform.settings.update`.
*/
Route::middleware(['auth', 'verified'])->prefix('admin/platform/settings/brand/images')->group(function (): void {
    Route::post('{image}', [BrandImageController::class, 'store'])->name('platform.brand_images.store');
    Route::delete('{image}', [BrandImageController::class, 'destroy'])->name('platform.brand_images.destroy');
});

/*
| The web app manifest (DES-0002 "PWA manifest", TASK-0035): public and
| without a session, so it can be cached.
*/
Route::get('manifest.webmanifest', WebManifestController::class)->withoutMiddleware('web')->name('platform.web_manifest');

/*
| The top-bar search (DES-0007 "Quick search", TASK-0057).
*/
Route::get('search', QuickSearchController::class)->middleware(['auth', 'verified'])->name('platform.search');

/*
| Tag suggestions for the tag input and the tag filter (DES-0005 "Tags").
*/
Route::get('platform/tags/suggestions', TagSuggestionController::class)->middleware(['auth', 'verified'])->name('platform.tags.suggestions');

/*
| Saved views of any list (DES-0005 "Saved views", TASK-0048); the
| controller authorises the list, the owner and sharing.
*/
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::post('platform/lists/{list}/views', [SavedViewController::class, 'store'])->where('list', '[a-z0-9_.-]+')->name('platform.saved_views.store');
    Route::put('platform/saved-views/{savedView}', [SavedViewController::class, 'update'])->name('platform.saved_views.update');
    Route::delete('platform/saved-views/{savedView}', [SavedViewController::class, 'destroy'])->name('platform.saved_views.destroy');
});

/*
| Invitation acceptance (DES-0003 "Users and invitations", TASK-0020): a
| guest page, rate limited to 30 requests a minute per IP.
*/
Route::middleware(['guest', 'throttle:invitations'])->group(function (): void {
    Route::get('invitations/{token}', [AcceptInvitationController::class, 'show'])->name('platform.invitations.show');
    Route::post('invitations/{token}', [AcceptInvitationController::class, 'store'])->name('platform.invitations.accept');
});

/*
| Files of queued CSV exports (DES-0007 "Exporters", TASK-0066). The link
| comes with the notification and works for the requester only.
*/
Route::get('exports/{exportRun}', ExportDownloadController::class)
    ->whereNumber('exportRun')
    ->middleware(['auth', 'verified', 'signed:relative'])
    ->name('platform.exports.download');

/*
| CSV imports (DES-0007 "Importers", TASK-0065). The controller authorises
| the importer; a run and its report are there only for who started it.
*/
Route::middleware(['auth', 'verified'])->prefix('imports')->whereNumber('importRun')->name('platform.imports.')->group(function (): void {
    Route::get('/', [ImportController::class, 'index'])->name('index');
    Route::post('/', [ImportController::class, 'store'])->middleware('throttle:10,1,list-import')->name('store');
    Route::get('{importRun}', [ImportController::class, 'show'])->name('show');
    Route::put('{importRun}', [ImportController::class, 'start'])->name('start');
    Route::post('{importRun}/resume', [ImportController::class, 'resume'])->name('resume');
    Route::post('{importRun}/cancel', [ImportController::class, 'cancel'])->name('cancel');
    Route::get('{importRun}/report', [ImportController::class, 'report'])->middleware('signed:relative')->name('report');
});

/*
| Documents a customer opens without signing in (DES-0009 "Public links").
| Modules add their own addresses under `/p/{token}/` with the same middleware.
*/
Route::get('p/{token}', PublicLinkController::class)
    ->middleware(['throttle:public-links', OpenPublicLink::ALIAS])
    ->name('platform.public_links.show');
