<?php

namespace App\Modules\Integrations\Models;

use App\Models\User;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Database\Factories\IntegrationConnectionFactory;
use App\Modules\Integrations\Enums\ConnectionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use SensitiveParameter;

/**
 * An authorised account at a provider (DES-0004 I2): install-wide, or a
 * user's own (a mailbox) when `user_id` is set. Morph alias
 * `integrations.connection`.
 *
 * Secrets live only in `credentials`, cast `encrypted:array`: hidden from
 * every array and JSON form, never fillable (set with `setCredentials()`),
 * and redacted by the audit writer (DES-0003 "Redaction"). Read them with
 * `secrets()`, which wraps them so they cannot be dumped or serialised by
 * accident. Secrets that can no longer be decrypted (the app key changed)
 * count as missing: `hasUnreadableCredentials()` tells that apart from none
 * stored. Written only by Integrations' Actions, which audit connect,
 * update and disconnect.
 *
 * @property int $id
 * @property string $provider
 * @property int|null $user_id
 * @property string $label
 * @property ConnectionStatus $status
 * @property array<string, string>|null $credentials
 * @property array<string, string>|null $settings
 * @property string|null $external_account_id
 * @property CarbonImmutable|null $token_expires_at
 * @property CarbonImmutable|null $last_success_at
 * @property CarbonImmutable|null $last_error_at
 * @property string|null $last_error
 * @property int|null $connected_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read User|null $connectedBy
 */
#[Fillable(['provider', 'user_id', 'label', 'status', 'settings', 'external_account_id', 'token_expires_at', 'last_success_at', 'last_error_at', 'last_error', 'connected_by'])]
#[Hidden(['credentials'])]
#[UseFactory(IntegrationConnectionFactory::class)]
class IntegrationConnection extends Model
{
    /** @use HasFactory<IntegrationConnectionFactory> */
    use HasFactory;

    /**
     * The width of `last_error`.
     */
    public const int MAX_ERROR_LENGTH = 500;

    /**
     * The user who owns a per-user connection.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    /**
     * The stored secrets; empty after a disconnect and when they cannot be
     * read.
     */
    public function secrets(): Credentials
    {
        try {
            return new Credentials($this->credentials ?? []);
        } catch (DecryptException) {
            return new Credentials;
        }
    }

    /**
     * Whether secrets are stored that cannot be decrypted, because `APP_KEY`
     * changed without `APP_PREVIOUS_KEYS` or the database came from an
     * install with another key. They have to be entered again.
     */
    public function hasUnreadableCredentials(): bool
    {
        try {
            return $this->credentials === null && $this->getAttributeFromArray('credentials') !== null;
        } catch (DecryptException) {
            return true;
        }
    }

    /**
     * What to tell administrators when the stored secrets cannot be read.
     */
    public static function unreadableCredentialsMessage(): string
    {
        return __('The stored keys can no longer be read. Enter them again, or disconnect.');
    }

    /**
     * Whether the settings hold these values. The order of the keys does not
     * count: MySQL returns JSON keys in its own order.
     *
     * @param  array<string, string>  $settings
     */
    public function hasSettings(array $settings): bool
    {
        $current = $this->settings ?? [];
        ksort($current);
        ksort($settings);

        return $current === $settings;
    }

    /**
     * Replaces the stored secrets; an empty set stores null.
     */
    public function setCredentials(#[SensitiveParameter] Credentials $credentials): void
    {
        $this->credentials = $credentials->isEmpty() ? null : $credentials->reveal();
    }

    /**
     * When the connection was last checked or used, successfully or not.
     */
    public function lastCheckedAt(): ?CarbonImmutable
    {
        if ($this->last_success_at === null || $this->last_error_at === null) {
            return $this->last_success_at ?? $this->last_error_at;
        }

        return $this->last_success_at->max($this->last_error_at);
    }

    /**
     * Compares `credentials` by its encrypted text: Eloquent would decrypt
     * the old value, which fails when it can no longer be read.
     *
     * @param  string  $key
     */
    public function originalIsEquivalent($key): bool
    {
        if ($key === 'credentials' && array_key_exists($key, $this->original)) {
            return $this->getAttributeFromArray($key) === $this->original[$key];
        }

        return parent::originalIsEquivalent($key);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'status' => ConnectionStatus::class,
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'token_expires_at' => 'datetime',
            'last_success_at' => 'datetime',
            'last_error_at' => 'datetime',
            'connected_by' => 'integer',
        ];
    }
}
