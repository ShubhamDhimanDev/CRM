<?php

namespace App\Modules\Platform\Database\Factories;

use App\Modules\Platform\Enums\ReleaseKind;
use App\Modules\Platform\Enums\ReleaseStatus;
use App\Modules\Platform\Models\CrmRelease;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Install and upgrade runs for tests. Real rows are written by `crm:install`
 * and `crm:upgrade` only.
 *
 * @extends Factory<CrmRelease>
 */
class CrmReleaseFactory extends Factory
{
    /**
     * @var class-string<CrmRelease>
     */
    protected $model = CrmRelease::class;

    /**
     * Define the model's default state: a completed install of the code version.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => ReleaseKind::Install,
            'version' => (string) config('crm.version'),
            'from_version' => null,
            'status' => ReleaseStatus::Completed,
            'answers' => null,
            'error' => null,
            'started_at' => CarbonImmutable::now('UTC')->subMinute(),
            'finished_at' => CarbonImmutable::now('UTC'),
        ];
    }

    /**
     * A completed install of the given version.
     */
    public function installed(string $version): static
    {
        return $this->state(fn (): array => ['kind' => ReleaseKind::Install, 'version' => $version, 'from_version' => null]);
    }

    /**
     * An upgrade from one version to another.
     */
    public function upgrade(string $from, string $to): static
    {
        return $this->state(fn (): array => ['kind' => ReleaseKind::Upgrade, 'version' => $to, 'from_version' => $from]);
    }

    /**
     * A run that stopped with an error.
     */
    public function failed(): static
    {
        return $this->state(fn (): array => ['status' => ReleaseStatus::Failed, 'error' => 'RuntimeException: Something broke.']);
    }

    /**
     * A run that never finished.
     */
    public function running(): static
    {
        return $this->state(fn (): array => ['status' => ReleaseStatus::Running, 'finished_at' => null]);
    }
}
