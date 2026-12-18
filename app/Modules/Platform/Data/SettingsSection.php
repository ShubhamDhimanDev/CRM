<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Enums\AdminGroup;
use Closure;

/**
 * One admin settings page a module registers with
 * `Contracts\SettingsSectionRegistry` (DES-0002 "Settings-section registry",
 * amendment 2026-12-14 P8).
 *
 * A section backed by a settings group is edited through the generic admin
 * settings routes (`admin.settings.edit` / `admin.settings.update`) at
 * `/admin/<module>/settings/<group>`, with underscores written as hyphens,
 * for example `/admin/platform/settings/payment-terms`. A table-backed
 * section (no settings class) names its own route instead.
 */
final readonly class SettingsSection
{
    /**
     * @param  string  $key  The group key it edits, `<module-key>.<group>`, for example `platform.brand`
     * @param  string  $module  The owning module key; the section disappears while the module is disabled
     * @param  string  $label  Menu text and page title
     * @param  AdminGroup  $group  The admin menu heading it is listed under
     * @param  string  $page  The Inertia page, for example `platform/admin/settings/brand`
     * @param  string  $permission  The ability required to open and save it, for example `platform.settings.update`
     * @param  class-string<SettingsGroup>|null  $settingsClass  The settings group it edits; null for table-backed sections
     * @param  int  $order  Sort order inside its group (lower first); equal orders sort by label
     * @param  string|null  $description  One sentence under the page title
     * @param  bool  $confirmsPassword  Whether opening and saving it needs a recent password confirmation (P8)
     * @param  list<string>|null  $fields  The top-level group keys the page may change; null for every key. Keys left out (for example generated image paths) can never be written through the page
     * @param  Closure|null  $props  Extra page props, called through the container only when the page renders
     * @param  string|null  $route  The route name of a table-backed section's own page
     * @param  Closure|null  $afterSave  Called through the container after a save, with the saved group as `$saved`; may return a toast (`array{type: string, message: string}`) shown instead of the success toast, or null
     */
    public function __construct(
        public string $key,
        public string $module,
        public string $label,
        public AdminGroup $group,
        public string $page,
        public string $permission,
        public ?string $settingsClass = null,
        public int $order = 100,
        public ?string $description = null,
        public bool $confirmsPassword = false,
        public ?array $fields = null,
        public ?Closure $props = null,
        public ?string $route = null,
        public ?Closure $afterSave = null,
    ) {}

    /**
     * The URL segment of the module, for example `platform`.
     */
    public function moduleSlug(): string
    {
        return str_replace('_', '-', $this->module);
    }

    /**
     * The URL segment of the section, for example `payment-terms` for `platform.payment_terms`.
     */
    public function slug(): string
    {
        return str_replace('_', '-', substr($this->key, strlen($this->module) + 1));
    }

    /**
     * The parameters of the generic admin settings routes.
     *
     * @return array{module: string, section: string}
     */
    public function routeParameters(): array
    {
        return ['module' => $this->moduleSlug(), 'section' => $this->slug()];
    }

    /**
     * The group keys the page may change: the declared fields, else every
     * key of the settings group.
     *
     * @return list<string>
     */
    public function editableFields(): array
    {
        if ($this->fields !== null) {
            return $this->fields;
        }

        return $this->settingsClass === null ? [] : array_keys($this->settingsClass::defaults());
    }

    /**
     * What every section page receives as its `section` prop.
     *
     * @return array{key: string, label: string, description: string|null, module: string, slug: string, confirmsPassword: bool}
     */
    public function toPageProps(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'description' => $this->description,
            'module' => $this->moduleSlug(),
            'slug' => $this->slug(),
            'confirmsPassword' => $this->confirmsPassword,
        ];
    }
}
