<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use App\Modules\Platform\Data\DashboardSection;
use InvalidArgumentException;

/**
 * The sections modules add to the dashboard. Bound as a singleton by
 * Platform; a module registers its sections from its provider's `boot()`
 * with `callAfterResolving`. A section shows while its module is on, the
 * user has its permission and its props are not null.
 */
final class DashboardRegistry
{
    /**
     * @var array<string, DashboardSection>
     */
    private array $sections = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    public function register(DashboardSection ...$sections): void
    {
        foreach ($sections as $section) {
            if (array_key_exists($section->key, $this->sections)) {
                throw new InvalidArgumentException("Dashboard section [{$section->key}] is already registered.");
            }

            $this->sections[$section->key] = $section;
        }
    }

    /**
     * Whether the user may see any section, without reading its figures.
     */
    public function hasAnyFor(User $user): bool
    {
        return $this->allowed($user) !== [];
    }

    /**
     * The sections of the user's dashboard, in order.
     *
     * @return list<array{key: string, label: string, component: string, props: array<string, mixed>}>
     */
    public function forUser(User $user): array
    {
        $shown = [];

        foreach ($this->allowed($user) as $section) {
            $props = ($section->props)($user);

            if ($props !== null) {
                $shown[] = ['key' => $section->key, 'label' => $section->label, 'component' => $section->component, 'props' => $props];
            }
        }

        return $shown;
    }

    /**
     * @return list<DashboardSection>
     */
    private function allowed(User $user): array
    {
        // Resolved here, not injected: it is scoped to the request and this registry is not.
        $visibility = app(RecordVisibility::class);
        $sections = array_filter(
            $this->sections,
            fn (DashboardSection $section): bool => (! $this->modules->has($section->module) || $this->modules->isEnabled($section->module))
                && ($section->permission === null || $visibility->permits($user, $section->permission)),
        );
        usort($sections, fn (DashboardSection $a, DashboardSection $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $sections;
    }
}
