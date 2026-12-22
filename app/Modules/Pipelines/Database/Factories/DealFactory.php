<?php

namespace App\Modules\Pipelines\Database\Factories;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Enums\DealPriority;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Deals for tests and demo data. Real rows are written by Pipelines' Actions
 * and `CaptureLead`, which also write the stage history and timeline.
 *
 * A deal lands in its pipeline's first open stage; the won and lost states
 * use the pipeline's won or lost stage. A missing stage is created, so
 * `Pipeline::factory()->withStages()` and a bare pipeline both work.
 *
 * `value` stays null by default: writing one needs the install currency
 * (`platform.regional.currency`), so set it in the test before `withValue()`.
 *
 * @extends Factory<Deal>
 */
class DealFactory extends Factory
{
    /**
     * @var class-string<Deal>
     */
    protected $model = Deal::class;

    /**
     * Define the model's default state: an open, unassigned deal of a new
     * contact in a new pipeline.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'contact_id' => Contact::factory(),
            'pipeline_id' => Pipeline::factory(),
            'stage_id' => fn (array $attributes): int => self::stageOfType((int) $attributes['pipeline_id'], StageType::Open),
            'status' => DealStatus::Open,
            'value' => null,
            'priority' => DealPriority::Normal,
            'owner_id' => null,
            'team_id' => null,
            'stage_entered_at' => now(),
        ];
    }

    /**
     * In the given stage, with the status of its type.
     */
    public function inStage(PipelineStage $stage): static
    {
        return $this->state(fn (): array => [
            'pipeline_id' => $stage->pipeline_id,
            'stage_id' => $stage->id,
            'status' => $stage->type->dealStatus(),
        ]);
    }

    public function ownedBy(User $user, ?Team $team = null): static
    {
        return $this->state(fn (): array => [
            'owner_id' => $user->id,
            'team_id' => $team?->id,
        ]);
    }

    /**
     * In the team's queue: no owner.
     */
    public function inTeam(Team $team): static
    {
        return $this->state(fn (): array => ['owner_id' => null, 'team_id' => $team->id]);
    }

    /**
     * With a value; the install currency must be set first.
     *
     * @param  numeric-string  $value
     */
    public function withValue(string $value): static
    {
        return $this->state(fn (): array => ['value' => $value]);
    }

    public function won(): static
    {
        return $this->state(fn (): array => [
            'stage_id' => fn (array $attributes): int => self::stageOfType((int) $attributes['pipeline_id'], StageType::Won),
            'status' => DealStatus::Won,
            'won_at' => now(),
            'closed_at' => now(),
        ]);
    }

    public function lost(?LostReason $reason = null): static
    {
        return $this->state(fn (): array => [
            'stage_id' => fn (array $attributes): int => self::stageOfType((int) $attributes['pipeline_id'], StageType::Lost),
            'status' => DealStatus::Lost,
            'lost_reason_id' => $reason->id ?? LostReason::factory(),
            'lost_at' => now(),
            'closed_at' => now(),
        ]);
    }

    /**
     * The pipeline's first stage of the type, created when it has none.
     */
    private static function stageOfType(int $pipelineId, StageType $type): int
    {
        $stageId = PipelineStage::query()
            ->where('pipeline_id', $pipelineId)
            ->where('type', $type)
            ->whereNull('archived_at')
            ->orderBy('position')
            ->orderBy('id')
            ->value('id');

        if (is_int($stageId)) {
            return $stageId;
        }

        $factory = PipelineStage::factory()->state(['pipeline_id' => $pipelineId]);

        $stage = match ($type) {
            StageType::Open => $factory->create(),
            StageType::Won => $factory->won()->create(),
            StageType::Lost => $factory->lost()->create(),
        };

        return $stage->id;
    }
}
