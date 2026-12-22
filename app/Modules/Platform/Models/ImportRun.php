<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Database\Factories\ImportRunFactory;
use App\Modules\Platform\Enums\ImportRunStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A CSV import (DES-0007 "Import and export runs", #14). Morph alias
 * `platform.import_run`.
 *
 * `importer` is a registered importer key such as `leads.deals`; `mapping`
 * maps CSV columns to field keys; `options` holds the source, pipeline,
 * default owner and whether existing contacts are updated.
 * `processed_rows` is the checkpoint a retried run resumes from. The upload
 * and the report live on the private disk; only the user who started the
 * run sees it (and audit viewers, through the audit log).
 *
 * @property int $id
 * @property string $importer
 * @property ImportRunStatus $status
 * @property string $file_path
 * @property string $original_filename
 * @property array<string, string>|null $mapping
 * @property array<string, mixed>|null $options
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $created_count
 * @property int $updated_count
 * @property int $rejected_count
 * @property string|null $report_path
 * @property int $started_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $starter
 */
#[Fillable(['importer', 'status', 'file_path', 'original_filename', 'mapping', 'options', 'total_rows', 'processed_rows', 'created_count', 'updated_count', 'rejected_count', 'report_path', 'started_by', 'started_at', 'finished_at'])]
#[UseFactory(ImportRunFactory::class)]
class ImportRun extends Model
{
    /** @use HasFactory<ImportRunFactory> */
    use HasFactory;

    public const string ALIAS = 'platform.import_run';

    /**
     * @return BelongsTo<User, $this>
     */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportRunStatus::class,
            'mapping' => 'array',
            'options' => 'array',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'created_count' => 'integer',
            'updated_count' => 'integer',
            'rejected_count' => 'integer',
            'started_by' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
