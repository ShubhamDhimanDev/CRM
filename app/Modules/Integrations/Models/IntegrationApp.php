<?php

namespace App\Modules\Integrations\Models;

use App\Modules\Integrations\Models\Concerns\StoresCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * The client's own developer app at a provider (DES-0004 I2), one per
 * provider: what the sign-in and the webhook signatures need. Morph alias
 * `integrations.app`. Written only by `Actions\SaveProviderApp`, which
 * audits it.
 *
 * @property int $id
 * @property string $provider
 * @property array<string, string>|null $credentials
 * @property array<string, string>|null $settings
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['provider', 'settings', 'updated_by'])]
#[Hidden(['credentials'])]
class IntegrationApp extends Model
{
    use StoresCredentials;

    /**
     * A plain value such as the app id.
     */
    public function setting(string $key): ?string
    {
        return $this->settings[$key] ?? null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'updated_by' => 'integer',
        ];
    }
}
