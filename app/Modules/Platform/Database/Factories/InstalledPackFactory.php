<?php

namespace App\Modules\Platform\Database\Factories;

use App\Modules\Platform\Models\InstalledPack;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The installed industry pack, for tests. The real row is written by
 * `Actions\ApplyPack` only.
 *
 * @extends Factory<InstalledPack>
 */
class InstalledPackFactory extends Factory
{
    /**
     * @var class-string<InstalledPack>
     */
    protected $model = InstalledPack::class;

    /**
     * Define the model's default state: the generic pack.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'generic',
            'version' => '1.0.0',
            'applied_at' => CarbonImmutable::now('UTC'),
            'last_applied_at' => CarbonImmutable::now('UTC'),
        ];
    }

    /**
     * The given pack key.
     */
    public function key(string $key): static
    {
        return $this->state(fn (): array => ['key' => $key]);
    }
}
