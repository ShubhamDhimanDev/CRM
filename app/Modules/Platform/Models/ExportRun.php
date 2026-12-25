<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Database\Factories\ExportRunFactory;
use App\Modules\Platform\Enums\ExportRunStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * A CSV export (DES-0007 "Import and export runs", A1). Morph alias
 * `platform.export_run`.
 *
 * `exporter` is the list key; `filters`, `columns`, `sort` and `search` are
 * the list state that was exported (DES-0005 format). Only exports too large
 * to stream have a run. The file lives on the private disk, only for the
 * requester, and is deleted after `expires_at` (7 days).
 *
 * @property int $id
 * @property string $exporter
 * @property ExportRunStatus $status
 * @property list<array<string, mixed>> $filters
 * @property list<string> $columns
 * @property array{column: string, direction: 'asc'|'desc'}|null $sort
 * @property string $search
 * @property int $row_count
 * @property string|null $file_path
 * @property int $requested_by
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $requester
 */
#[Fillable(['exporter', 'status', 'filters', 'columns', 'sort', 'search', 'row_count', 'file_path', 'requested_by', 'expires_at', 'finished_at'])]
#[UseFactory(ExportRunFactory::class)]
class ExportRun extends Model
{
    /** @use HasFactory<ExportRunFactory> */
    use HasFactory;

    public const string ALIAS = 'platform.export_run';

    /**
     * Export files are kept this many days.
     */
    public const int RETENTION_DAYS = 7;

    /**
     * The private disk the files are on.
     */
    public const string DISK = 'local';

    /**
     * Whether the file can still be downloaded.
     */
    public function isDownloadable(): bool
    {
        return $this->status === ExportRunStatus::Completed
            && $this->file_path !== null
            && $this->expires_at?->isFuture() === true;
    }

    /**
     * The signed path of the file, valid as long as the file is kept; it
     * works for the requester only.
     */
    public function downloadPath(): string
    {
        return URL::temporarySignedRoute('platform.exports.download', $this->expires_at ?? now(), ['exportRun' => $this->id], absolute: false);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ExportRunStatus::class,
            'filters' => 'array',
            'columns' => 'array',
            'sort' => 'array',
            'row_count' => 'integer',
            'requested_by' => 'integer',
            'expires_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
