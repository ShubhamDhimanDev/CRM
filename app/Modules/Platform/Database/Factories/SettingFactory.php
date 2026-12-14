<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Stored settings rows for tests and local seeding. Real rows are written by
 * `Actions\UpdateSettings` only, which also audits the change.
 *
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * @var class-string<Setting>
     */
    protected $model = Setting::class;

    /**
     * Define the model's default state: a brand group written by the installer.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'group' => BrandSettings::group(),
            'payload' => ['display_name' => fake()->company()],
            'updated_by' => null,
        ];
    }

    /**
     * A stored payload for the given group class.
     *
     * @param  class-string<SettingsGroup>  $group
     * @param  array<string, mixed>  $payload
     */
    public function forGroup(string $group, array $payload): static
    {
        return $this->state(fn (): array => [
            'group' => $group::group(),
            'payload' => $payload,
        ]);
    }

    /**
     * Saved by a user from the admin panel.
     */
    public function updatedBy(?User $user = null): static
    {
        return $this->state(fn (): array => [
            'updated_by' => $user ?? User::factory(),
        ]);
    }
}
