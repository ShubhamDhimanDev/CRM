<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Enums\ExportRunStatus;
use App\Modules\Platform\Models\ExportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Export runs for tests. Real rows are written by `QueueListExport`.
 *
 * @extends Factory<ExportRun>
 */
class ExportRunFactory extends Factory
{
    /**
     * @var class-string<ExportRun>
     */
    protected $model = ExportRun::class;

    /**
     * Define the model's default state: a queued export of the
     * deals list with no filters.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exporter' => 'pipelines.deals',
            'status' => ExportRunStatus::Queued,
            'filters' => [],
            'columns' => ['title', 'contact', 'stage', 'value'],
            'requested_by' => User::factory(),
        ];
    }

    public function completed(int $rows = 25): static
    {
        return $this->state(fn (): array => [
            'status' => ExportRunStatus::Completed,
            'row_count' => $rows,
            'file_path' => 'exports/'.fake()->uuid().'.csv',
            'finished_at' => now(),
            'expires_at' => now()->addDays(ExportRun::RETENTION_DAYS),
        ]);
    }
}
