<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Enums\ImportRunStatus;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Import runs for tests. Real rows are written by `StartImport` and
 * `RunImport`.
 *
 * @extends Factory<ImportRun>
 */
class ImportRunFactory extends Factory
{
    /**
     * @var class-string<ImportRun>
     */
    protected $model = ImportRun::class;

    /**
     * Define the model's default state: an uploaded contacts CSV
     * waiting for its column mapping.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'importer' => 'contacts.contacts',
            'status' => ImportRunStatus::Pending,
            'file_path' => 'imports/'.fake()->uuid().'.csv',
            'original_filename' => 'contacts.csv',
            'started_by' => User::factory(),
        ];
    }

    public function completed(int $created = 10, int $updated = 0, int $rejected = 0): static
    {
        return $this->state(fn (): array => [
            'status' => ImportRunStatus::Completed,
            'total_rows' => $created + $updated + $rejected,
            'processed_rows' => $created + $updated + $rejected,
            'created_count' => $created,
            'updated_count' => $updated,
            'rejected_count' => $rejected,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
    }
}
