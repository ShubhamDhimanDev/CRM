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
        'key' => 'platform.ledger',
        'module' => 'platform',
        'label' => 'Ledger',
        'group' => AdminGroup::Commerce,
        'page' => 'platform/admin/ledger',
        'permission' => 'platform.commerce_settings.update',
        'route' => 'dashboard',
        ...$overrides,
    ]);
}

it('refuses an invalid section', function (array $overrides, string $message) {
    expect(fn () => app(SettingsSectionRegistry::class)->add(platformSection($overrides)))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'key of another module' => [['key' => 'billing.ledger'], 'must be named'],
    'key that is not its group' => [['key' => 'platform.branding', 'settingsClass' => BrandSettings::class, 'route' => null], 'must have the key of the group it edits'],
    'neither class nor route' => [['route' => null], 'needs a settings class or a route'],
    'key already registered' => [['key' => 'platform.brand', 'settingsClass' => BrandSettings::class], 'is already registered'],
]);

it('links a table-backed section to its own route in the admin menu', function () {
    app(SettingsSectionRegistry::class)->add(platformSection(['order' => 25]));

    $commerce = collect(app(NavigationRegistry::class)->adminForUser(userWithRole(DefaultRole::Owner)))->firstWhere('key', 'commerce');

    expect($commerce['items'])->toContain(['key' => 'platform.ledger', 'label' => 'Ledger', 'href' => '/dashboard', 'confirmsPassword' => false])
        ->and(array_slice(array_column($commerce['items'], 'key'), 0, 4))
        ->toBe(['platform.tax', 'platform.numbering', 'platform.ledger', 'platform.payment_terms']);
});
