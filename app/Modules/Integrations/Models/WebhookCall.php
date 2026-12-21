<?php

namespace App\Modules\Integrations\Models;

use App\Modules\Integrations\Database\Factories\WebhookCallFactory;
use App\Modules\Integrations\Enums\WebhookStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A verified inbound webhook (DES-0004 I4), written by
 * `Actions\ReceiveWebhook` and handled by `Jobs\ProcessWebhookCall`. Morph
 * alias `integrations.webhook_call`.
 *
 * `payload` is the raw body as received. It may hold personal data, so it is
 * encrypted, hidden from every array and JSON form, and deleted with its row
 * (`model:prune`, scheduled by the Integrations provider).
 *
 * @property int $id
 * @property string $provider
 * @property string $event_id
 * @property string|null $event_type
 * @property int|null $connection_id
 * @property string $payload
 * @property array<string, string>|null $headers
 * @property WebhookStatus $status
 * @property int $attempts
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 * @property string|null $last_error
 * @property-read IntegrationConnection|null $connection
 */
#[DateFormat('Y-m-d H:i:s.v')]
#[Fillable(['provider', 'event_id', 'event_type', 'connection_id', 'payload', 'headers', 'status', 'attempts', 'received_at', 'processed_at', 'last_error'])]
#[Hidden(['payload'])]
#[UseFactory(WebhookCallFactory::class)]
class WebhookCall extends Model
{
    /** @use HasFactory<WebhookCallFactory> */
    use HasFactory, MassPrunable;

    /**
     * Handled and ignored calls are kept this many days.
     */
    public const int RETENTION_DAYS = 30;

    /**
     * Every other call is kept this many days, so a failure can be replayed.
     */
    public const int FAILED_RETENTION_DAYS = 90;

    /**
     * The width of `event_id`, `event_type` and `last_error`.
     */
    public const int MAX_EVENT_ID_LENGTH = 191;

    public const int MAX_EVENT_TYPE_LENGTH = 100;

    public const int MAX_ERROR_LENGTH = 1000;

    public $timestamps = false;

    /**
     * @return BelongsTo<IntegrationConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(IntegrationConnection::class, 'connection_id');
    }

    /**
     * The payload read as JSON; empty when it is not a JSON object or list.
     *
     * @return array<array-key, mixed>
     */
    public function json(): array
    {
        $decoded = json_decode($this->payload, associative: true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query): Builder => $query
            ->where(fn (Builder $done): Builder => $done
                ->whereIn('status', [WebhookStatus::Processed, WebhookStatus::Ignored])
                ->where('received_at', '<', now()->subDays(self::RETENTION_DAYS)))
            ->orWhere('received_at', '<', now()->subDays(self::FAILED_RETENTION_DAYS)));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'connection_id' => 'integer',
            'payload' => 'encrypted',
            'headers' => 'array',
            'status' => WebhookStatus::class,
            'attempts' => 'integer',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
