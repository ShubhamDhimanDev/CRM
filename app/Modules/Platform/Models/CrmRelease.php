<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Database\Factories\CrmReleaseFactory;
use App\Modules\Platform\Enums\ReleaseKind;
use App\Modules\Platform\Enums\ReleaseStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Throwable;

/**
 * One `crm:install` or `crm:upgrade` run (DES-0006 "Version store"). The
 * installed version is the `version` of the latest `completed` row; read it
 * through `Queries\InstalledVersion`. Written only by the install and
 * upgrade commands.
 *
 * @property int $id
 * @property ReleaseKind $kind
 * @property string $version
 * @property string|null $from_version
 * @property ReleaseStatus $status
 * @property array<string, mixed>|null $answers
 * @property string|null $error
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 */
#[Fillable(['kind', 'version', 'from_version', 'status', 'answers', 'error', 'started_at', 'finished_at'])]
#[UseFactory(CrmReleaseFactory::class)]
class CrmRelease extends Model
{
    /** @use HasFactory<CrmReleaseFactory> */
    use HasFactory;

    /**
     * The width of the `error` column.
     */
    public const int ERROR_MAX = 1000;

    public $timestamps = false;

    /**
     * Starts a new run, or restarts this one when it is resumed.
     *
     * @param  array<string, mixed>|null  $answers  Install answers without secrets
     */
    public static function start(ReleaseKind $kind, string $version, ?string $fromVersion, ?array $answers = null, ?self $resumed = null): self
    {
        $release = $resumed ?? new self(['kind' => $kind]);

        $release->fill([
            'version' => $version,
            'from_version' => $fromVersion,
            'status' => ReleaseStatus::Running,
            'answers' => $answers,
            'error' => null,
            'started_at' => CarbonImmutable::now('UTC'),
            'finished_at' => null,
        ])->save();

        return $release;
    }

    public function isCompleted(): bool
    {
        return $this->status === ReleaseStatus::Completed;
    }

    public function complete(): void
    {
        $this->update(['status' => ReleaseStatus::Completed, 'error' => null, 'finished_at' => CarbonImmutable::now('UTC')]);
    }

    /**
     * The error as shown and stored: the exception class and its first
     * message line, without the trace. A query error leaves out the SQL and
     * its bindings, which can hold personal data or a password hash.
     */
    public static function describeError(Throwable $exception): string
    {
        $message = $exception instanceof QueryException
            ? ($exception->getPrevious()?->getMessage() ?? 'the query failed')
            : $exception->getMessage();

        return mb_substr(class_basename($exception).': '.Str::before(trim($message), "\n"), 0, self::ERROR_MAX);
    }

    public function fail(Throwable $exception): void
    {
        $this->update([
            'status' => ReleaseStatus::Failed,
            'error' => self::describeError($exception),
            'finished_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ReleaseKind::class,
            'status' => ReleaseStatus::class,
            'answers' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
