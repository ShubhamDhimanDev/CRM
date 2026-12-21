<?php

namespace App\Modules\Platform\Database\Factories;

use App\Modules\Platform\Enums\PackRecordOutcome;
use App\Modules\Platform\Models\PackRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Seeded pack items, for tests. Real rows are written by `Actions\ApplyPack` only.
 *
 * @extends Factory<PackRecord>
 */
class PackRecordFactory extends Factory
{
    /**
     * @var class-string<PackRecord>
     */
    protected $model = PackRecord::class;

    /**
     * Define the model's default state: a role created by the generic pack.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pack_key' => 'generic',
            'section' => 'roles',
            'record_key' => fake()->unique()->slug(1, false),
            'record_type' => null,
            'record_id' => null,
            'outcome' => PackRecordOutcome::Created,
            'pack_version' => '1.0.0',
            'seeded_at' => CarbonImmutable::now('UTC'),
        ];
    }
}
