<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use App\Modules\Platform\Data\SettingsSection;
use InvalidArgumentException;

/**
 * The admin settings pages every module registers (DES-0002
 * "Settings-section registry", S9).
 *
 * Bound as a singleton by Platform; modules and extensions add their
 * sections from their service provider's `boot()` (through
 * `callAfterResolving`). Sections live in memory per process. Every section
 * a user may open also appears in the admin menu (`NavigationRegistry`).
 */
final class SettingsSectionRegistry
{
    /**
     * Sections keyed by section key, in registration order.
     *
     * @var array<string, SettingsSection>
     */
    private array $sections = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * Registers one or more sections.
     *
     * @throws InvalidArgumentException when a key is taken, is not `<module-key>.<group>`, does not match its settings group, or a section has neither a settings class nor a route
     */
    public function add(SettingsSection ...$sections): void
    {
        foreach ($sections as $section) {
            if (preg_match('/^'.preg_quote($section->module, '/').'\.[a-z][a-z0-9_]*$/', $section->key) !== 1) {
                throw new InvalidArgumentException("Settings section [{$section->key}] must be named `<module-key>.<group>` in snake_case with its module key [{$section->module}].");
            }

            if ($section->settingsClass !== null && $section->settingsClass::group() !== $section->key) {
                throw new InvalidArgumentException("Settings section [{$section->key}] must have the key of the group it edits [{$section->settingsClass::group()}].");
            }

            if ($section->settingsClass === null && $section->route === null) {
                throw new InvalidArgumentException("Settings section [{$section->key}] needs a settings class or a route.");
            }

            if (array_key_exists($section->key, $this->sections)) {
                throw new InvalidArgumentException("Settings section [{$section->key}] is already registered.");
            }

            $this->sections[$section->key] = $section;
        }
    }

    /**
     * Every registered section keyed by section key, in registration order.
     *
     * @return array<string, SettingsSection>
     */
    public function all(): array
    {
        return $this->sections;
    }

    public function get(string $key): ?SettingsSection
    {
        return $this->sections[$key] ?? null;
    }

    /**
     * The section at `/admin/<module>/settings/<section>`, or null when none
     * is registered there.
     */
    public function findBySlugs(string $moduleSlug, string $sectionSlug): ?SettingsSection
    {
        foreach ($this->sections as $section) {
            if ($section->moduleSlug() === $moduleSlug && $section->slug() === $sectionSlug) {
                return $section;
            }
        }

        return null;
    }

    /**
     * Whether the section's module is enabled.
     */
    public function isAvailable(SettingsSection $section): bool
    {
        return $this->modules->isEnabled($section->module);
    }

    /**
     * The sections this user may open: those of enabled modules whose
     * permission the user passes, sorted by admin group, then order, then label.
     *
     * @return list<SettingsSection>
     */
    public function forUser(User $user): array
    {
        $visible = array_values(array_filter(
            $this->sections,
            fn (SettingsSection $section): bool => $this->isAvailable($section) && $user->can($section->permission),
        ));

        usort($visible, fn (SettingsSection $a, SettingsSection $b): int => [$a->group->position(), $a->order, $a->label] <=> [$b->group->position(), $b->order, $b->label]);

        return $visible;
    }
}
