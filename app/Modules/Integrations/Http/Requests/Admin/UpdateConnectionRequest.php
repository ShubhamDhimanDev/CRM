<?php

namespace App\Modules\Integrations\Http\Requests\Admin;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the edit form of a connection: the label, the provider's
 * settings and any new secrets. A blank secret keeps the stored value.
 */
class UpdateConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $connection = $this->route('connection');

        return $connection instanceof IntegrationConnection
            && ($this->user()?->can('update', $connection) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:100'],
            ...($this->definition()?->rules(creating: false) ?? []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->definition()?->attributes() ?? [];
    }

    /**
     * The new secrets entered; blank fields are left out.
     */
    public function credentials(): Credentials
    {
        $credentials = $this->validated('credentials');

        return new Credentials(is_array($credentials) ? $credentials : []);
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $settings = $this->validated('settings');

        return is_array($settings) ? $settings : [];
    }

    private function definition(): ?ProviderDefinition
    {
        $connection = $this->route('connection');

        return $connection instanceof IntegrationConnection
            ? app(ProviderRegistry::class)->get($connection->provider)
            : null;
    }
}
