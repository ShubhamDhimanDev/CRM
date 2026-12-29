<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Email sequences for tests, without their automation rule. A sequence that
 * sends is made with `Actions\SaveEmailSequence`.
 *
 * @extends Factory<EmailSequence>
 */
class EmailSequenceFactory extends Factory
{
    /**
     * @var class-string<EmailSequence>
     */
    protected $model = EmailSequence::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Follow up quotes',
            'stage_id' => PipelineStage::factory(),
            'stops_on_reply' => true,
            'is_active' => false,
        ];
    }
}
