<?php

namespace App\Modules\Contacts\Contracts;

use App\Models\User;
use App\Modules\Contacts\Data\CompanyPanel;
use App\Modules\Contacts\Models\Company;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use InvalidArgumentException;

/**
 * The panels modules add to the company page (DES-0026), because Contacts
 * reads no other module's tables. Works as `ContactPanelRegistry`.
 */
final class CompanyPanelRegistry
{
    /**
     * @var array<string, CompanyPanel>
     */
    private array $panels = [];

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly RecordVisibility $visibility,
    ) {}

    public function register(CompanyPanel ...$panels): void
    {
        foreach ($panels as $panel) {
            if (array_key_exists($panel->key, $this->panels)) {
                throw new InvalidArgumentException("Company panel [{$panel->key}] is already registered.");
            }

            $this->panels[$panel->key] = $panel;
        }
    }

    /**
     * The panels to show on this company's page for the user, in order.
     *
     * @return list<array{key: string, label: string, component: string, props: array<string, mixed>}>
     */
    public function forCompany(Company $company, User $user): array
    {
        $panels = array_filter(
            $this->panels,
            fn (CompanyPanel $panel): bool => (! $this->modules->has($panel->module) || $this->modules->isEnabled($panel->module))
                && ($panel->permission === null || $this->visibility->permits($user, $panel->permission)),
        );
        usort($panels, fn (CompanyPanel $a, CompanyPanel $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        $shown = [];

        foreach ($panels as $panel) {
            $props = ($panel->props)($company, $user);

            if ($props !== null) {
                $shown[] = ['key' => $panel->key, 'label' => $panel->label, 'component' => $panel->component, 'props' => $props];
            }
        }

        return $shown;
    }
}
