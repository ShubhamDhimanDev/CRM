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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * A CSV import (DES-0007 "Import and export runs", #14). Morph alias
 * `platform.import_run`.
 *
 * `importer` is a registered importer key such as `leads.deals`; `mapping`
 * maps column positions (from 0) to field keys; `options` holds the source, pipeline,
 * default owner and whether existing contacts are updated.
 * `processed_rows` is the checkpoint a retried run resumes from. The upload
 * and the report live on the private disk; only the user who started the
 * run sees it (and audit viewers, through the audit log).
 *
 * @property int $id
 * @property string $importer
 * @property ImportRunStatus $status
 * @property string|null $file_path
 * @property string $original_filename
 * @property array<int, string>|null $mapping
 * @property array<string, mixed>|null $options
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $created_count
 * @property int $updated_count
 * @property int $rejected_count
 * @property string|null $report_path
 * @property string|null $failure_reason
 * @property int $started_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $starter
 */
#[Fillable(['importer', 'status', 'file_path', 'original_filename', 'mapping', 'options', 'total_rows', 'processed_rows', 'created_count', 'updated_count', 'rejected_count', 'report_path', 'failure_reason', 'started_by', 'started_at', 'finished_at'])]
#[UseFactory(ImportRunFactory::class)]
class ImportRun extends Model
{
    /** @use HasFactory<ImportRunFactory> */
    use HasFactory;

    public const string ALIAS = 'platform.import_run';

    /**
     * The uploaded file and the report are kept this many days after the
     * import ended.
     */
    public const int RETENTION_DAYS = 7;

    /**
     * The private disk the files are on. It has to be a local disk, because
     * the report grows row by row.
     */
    public const string DISK = 'local';

    /**
     * Whether it still waits for something: its mapping, a worker, or the
     * rest of its rows.
     */
    public function isOpen(): bool
    {
        return in_array($this->status, [ImportRunStatus::Pending, ImportRunStatus::Mapping, ImportRunStatus::Queued, ImportRunStatus::Running], true);
    }

    public function hasFile(): bool
    {
        return $this->file_path !== null && Storage::disk(self::DISK)->exists($this->file_path);
    }

    /**
     * Whether the report is finished and can still be downloaded.
     */
    public function hasReport(): bool
    {
        return $this->report_path !== null && ! $this->isOpen() && $this->reportExpiresAt()?->isFuture() === true;
    }

    public function reportExpiresAt(): ?CarbonImmutable
    {
        return $this->finished_at?->addDays(self::RETENTION_DAYS);
    }

    /**
     * The signed path of the report; it works for the user who started the
     * import only.
     */
    public function reportUrl(): string
    {
        return URL::temporarySignedRoute('platform.imports.report', $this->reportExpiresAt() ?? now(), ['importRun' => $this->id], absolute: false);
    }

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
