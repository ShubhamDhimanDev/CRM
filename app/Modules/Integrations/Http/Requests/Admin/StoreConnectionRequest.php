<?php

namespace App\Modules\Integrations\Http\Requests\Admin;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the connect form of a provider: the label and the provider's
 * own fields (`settings.*` plain, `credentials.*` secret). `credentials` is
 * never flashed back to the session on a validation error (Integrations
 * adds it to the exception handler's `dontFlash`).
 */
class StoreConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', IntegrationConnection::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::in(array_keys(app(ProviderRegistry::class)->all()))],
            'label' => ['required', 'string', 'max:100'],
            ...($this->definition()?->rules(creating: true) ?? []),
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
     * The secrets entered, wrapped so they cannot be dumped by accident.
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
        $provider = $this->input('provider');

        return is_string($provider) ? app(ProviderRegistry::class)->get($provider) : null;
    }
}
