<?php

namespace App\Modules\Platform\Database\PackSeeders;

use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\PlatformModule;

/**
 * The `modules` pack section (DES-0006): a module's state at install,
 * record key = module key, for example `['key' => 'quotes', 'enabled' => true]`.
 *
 * A module that does not exist yet is pending until the release that ships
 * it. A module someone already switched is adopted; otherwise the state is
 * set through `SetModuleEnabled`, which enforces the module rules.
 */
class ModulesSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly Settings $settings,
        private readonly SetModuleEnabled $setModuleEnabled,
    ) {}

    public static function section(): string
    {
        return 'modules';
    }

    public static function module(): string
    {
        return PlatformModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['regex:/^[a-z][a-z0-9]*$/'],
            'enabled' => ['required', 'boolean'],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        return $this->modules->has($this->recordKey($item)) ? null : 'the module does not exist yet';
    }

    public function find(array $item): ?SeededRecord
    {
        $states = $this->settings->get(ModuleSettings::class)->states;

        return array_key_exists($this->recordKey($item), $states) ? new SeededRecord('platform.setting') : null;
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        $this->setModuleEnabled->handle(null, $this->recordKey($item), (bool) $item['enabled']);

        return new SeededRecord('platform.setting');
    }
}
