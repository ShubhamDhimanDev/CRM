<?php

namespace App\Modules\Platform\Database\PackSeeders;

use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\PlatformModule;
use LogicException;

/**
 * The `settings` pack section (DES-0006): one settings field per item,
 * record key = `<group>.<field>`, for example
 * `['key' => 'platform.regional.business_days', 'value' => [1, 2, 3, 4, 5, 6]]`.
 *
 * Each module registers the settings groups packs may set in
 * `PackSectionRegistry`; an item for a group not registered yet is pending.
 * A field applies only while it has never been written: it still holds the
 * group default and no user ever saved it. Otherwise it is adopted. The
 * value is saved through `UpdateSettings`, which validates the whole group.
 */
class SettingsSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly PackSectionRegistry $registry,
        private readonly Settings $settings,
        private readonly UpdateSettings $updateSettings,
    ) {}

    public static function section(): string
    {
        return 'settings';
    }

    public static function module(): string
    {
        return PlatformModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['regex:/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){2,}$/'],
            'value' => ['present'],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        $field = $this->registry->settingsFieldOf($this->recordKey($item));

        if ($field === null) {
            return 'its settings group is not registered yet';
        }

        [$group, $name] = $field;

        return array_key_exists($name, $group::defaults()) ? null : "the group has no field [{$name}] yet";
    }

    public function find(array $item): ?SeededRecord
    {
        [$group, $name] = $this->fieldOf($item);

        return $this->hasBeenWritten($group, $name) ? new SeededRecord('platform.setting') : null;
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        [$group, $name] = $this->fieldOf($item);

        $this->updateSettings->handle(null, $group, [$name => $item['value']]);

        return new SeededRecord('platform.setting');
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{class-string<SettingsGroup>, string}
     */
    private function fieldOf(array $item): array
    {
        return $this->registry->settingsFieldOf($this->recordKey($item))
            ?? throw new LogicException("Settings item [{$item['key']}] has no registered group.");
    }

    /**
     * Whether the field differs from the group default, or a user has saved
     * it (even back to the default), according to the audit log.
     *
     * @param  class-string<SettingsGroup>  $group
     */
    private function hasBeenWritten(string $group, string $name): bool
    {
        $current = $this->settings->get($group)->toArray();
        $default = $group::fromArray([])->toArray();

        if (($current[$name] ?? null) !== ($default[$name] ?? null)) {
            return true;
        }

        return AuditLog::query()
            ->where('event', UpdateSettings::AUDIT_EVENT)
            ->where('subject_type', 'platform.setting')
            ->where('subject_label', $group::group())
            ->where('actor_type', ActorType::User)
            ->get(['id', 'diff'])
            ->contains(fn (AuditLog $entry): bool => array_key_exists($name, $entry->diff['after'] ?? []));
    }
}
