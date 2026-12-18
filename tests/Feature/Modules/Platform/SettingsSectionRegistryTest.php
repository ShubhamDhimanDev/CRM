<?php

use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;

/**
 * A section of the Platform module with the given overrides.
 *
 * @param  array<string, mixed>  $overrides
 */
function platformSection(array $overrides = []): SettingsSection
{
    return new SettingsSection(...[
        'key' => 'platform.documents',
        'module' => 'platform',
        'label' => 'Documents',
        'group' => AdminGroup::Commerce,
        'page' => 'platform/admin/documents',
        'permission' => 'platform.commerce_settings.update',
        'route' => 'dashboard',
        ...$overrides,
    ]);
}

it('refuses an invalid section', function (array $overrides, string $message) {
    expect(fn () => app(SettingsSectionRegistry::class)->add(platformSection($overrides)))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'key of another module' => [['key' => 'billing.documents'], 'must be named'],
    'key that is not its group' => [['key' => 'platform.branding', 'settingsClass' => BrandSettings::class, 'route' => null], 'must have the key of the group it edits'],
    'neither class nor route' => [['route' => null], 'needs a settings class or a route'],
    'key already registered' => [['key' => 'platform.brand', 'settingsClass' => BrandSettings::class], 'is already registered'],
]);

it('links a table-backed section to its own route in the admin menu', function () {
    app(SettingsSectionRegistry::class)->add(platformSection(['order' => 20]));

    $commerce = collect(app(NavigationRegistry::class)->adminForUser(userWithRole(DefaultRole::Owner)))->firstWhere('key', 'commerce');

    expect($commerce['items'])->toBe([
        ['key' => 'platform.tax', 'label' => 'Tax', 'href' => '/admin/platform/settings/tax', 'confirmsPassword' => false],
        ['key' => 'platform.documents', 'label' => 'Documents', 'href' => '/dashboard', 'confirmsPassword' => false],
        ['key' => 'platform.payment_terms', 'label' => 'Payment terms', 'href' => '/admin/platform/settings/payment-terms', 'confirmsPassword' => true],
    ]);
});
