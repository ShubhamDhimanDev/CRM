<?php

namespace App\Modules\Integrations\Database\Factories;

use App\Models\User;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;

/**
 * Integration connections for tests. Real rows are written only by
 * Integrations' Actions.
 *
 * @extends Factory<IntegrationConnection>
 */
class IntegrationConnectionFactory extends Factory
{
    /**
     * @var class-string<IntegrationConnection>
     */
    protected $model = IntegrationConnection::class;

    /**
     * Define the model's default state: an active install-wide connection
     * with an API key, checked a moment ago.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => 'fake',
            'user_id' => null,
            'label' => fake()->words(2, true),
            'status' => ConnectionStatus::Active,
            'settings' => [],
            'external_account_id' => null,
            'last_success_at' => now()->subMinutes(5),
            'last_error_at' => null,
            'last_error' => null,
            'connected_by' => null,
        ];
    }

    /**
     * Stores the given secrets (they are not fillable).
     *
     * @param  array<string, string>  $values
     */
    public function withCredentials(array $values): static
    {
        return $this->afterMaking(function (IntegrationConnection $connection) use ($values): void {
            $connection->setCredentials(new Credentials($values));
        });
    }

    /**
     * Holds secrets encrypted with another app key, as after an `APP_KEY`
     * change without `APP_PREVIOUS_KEYS`.
     */
    public function withUnreadableCredentials(): static
    {
        return $this->afterCreating(function (IntegrationConnection $connection): void {
            $encrypter = new Encrypter(random_bytes(32), 'aes-256-cbc');

            DB::table($connection->getTable())
                ->where('id', $connection->id)
                ->update(['credentials' => $encrypter->encryptString((string) json_encode(['api_key' => 'lost']))]);

            $connection->refresh();
        });
    }

    public function forProvider(string $provider): static
    {
        return $this->state(fn (): array => ['provider' => $provider]);
    }

    /**
     * Saved, not checked yet.
     */
    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => ConnectionStatus::Pending,
            'last_success_at' => null,
        ]);
    }

    /**
     * The last check failed.
     */
    public function failing(string $message = 'HTTP 401 (invalid_api_key)'): static
    {
        return $this->state(fn (): array => [
            'status' => ConnectionStatus::Error,
            'last_error_at' => now()->subMinute(),
            'last_error' => $message,
        ]);
    }

    /**
     * Disconnected by an administrator: no credentials left.
     */
    public function disconnected(): static
    {
        return $this->state(fn (): array => [
            'status' => ConnectionStatus::Disconnected,
        ])->afterMaking(function (IntegrationConnection $connection): void {
            $connection->setCredentials(new Credentials);
        });
    }

    /**
     * A user's own connection (a mailbox).
     */
    public function forUser(?User $user = null): static
    {
        return $this->state(fn (): array => [
            'user_id' => $user->id ?? User::factory(),
        ]);
    }
}
