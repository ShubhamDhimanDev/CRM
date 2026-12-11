<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Database\Factories\AuditLogFactory;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Models\Builders\AuditLogBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One entry of the append-only audit log (DES-0003 "Audit log", A8).
 *
 * Rows are written by `Actions\RecordAudit` only and are never changed or
 * removed by the application: saving an existing row, deleting, and the
 * builder's bulk update/delete paths all throw. Other modules read entries
 * through `Queries\AuditLogQuery`.
 *
 * @property int $id
 * @property CarbonImmutable $occurred_at
 * @property string $event
 * @property ActorType $actor_type
 * @property int|null $actor_id
 * @property string|null $actor_label
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $subject_label
 * @property array{before: array<string, mixed>, after: array<string, mixed>}|null $diff
 * @property array<string, mixed>|null $context
 * @property AuditSource $source
 * @property string|null $request_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property-read User|null $actor
 */
#[Fillable([
    'event',
    'actor_type',
    'actor_id',
    'actor_label',
    'subject_type',
    'subject_id',
    'subject_label',
    'diff',
    'context',
    'source',
    'request_id',
    'ip_address',
    'user_agent',
])]
#[DateFormat('Y-m-d H:i:s.v')]
#[UseEloquentBuilder(AuditLogBuilder::class)]
#[UseFactory(AuditLogFactory::class)]
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    /**
     * `occurred_at` is the creation time; there is no update time.
     */
    public const CREATED_AT = 'occurred_at';

    public const UPDATED_AT = null;

    /**
     * The user who made the change, when `actor_type` is `user`.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Inserts a new entry; refuses to save an entry that already exists.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws LogicException
     */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw self::immutable('update');
        }

        return parent::save($options);
    }

    /**
     * @throws LogicException
     */
    public function delete(): never
    {
        throw self::immutable('delete');
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     * @param  string  $method
     *
     * @throws LogicException
     */
    protected function incrementOrDecrement($column, $amount, $extra, $method): never
    {
        throw self::immutable($method);
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     *
     * @throws LogicException
     */
    protected function incrementOrDecrementEach(array $columns, array $extra, string $method): never
    {
        throw self::immutable($method);
    }

    /**
     * The exception every refused write throws.
     */
    public static function immutable(string $operation): LogicException
    {
        return new LogicException("Audit log entries are append-only: [{$operation}] is not allowed.");
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'actor_type' => ActorType::class,
            'actor_id' => 'integer',
            'subject_id' => 'integer',
            'diff' => 'array',
            'context' => 'array',
            'source' => AuditSource::class,
        ];
    }
}
