<?php

namespace App\Modules\Integrations\Http\Requests\Admin;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the form of a provider's developer app. A blank secret keeps the
 * stored value; `SaveProviderApp` checks that none is missing. `credentials`
 * is never flashed back to the session.
 */
class UpdateProviderAppRequest extends FormRequest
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
        return $this->form()->rules(creating: false);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->form()->attributes();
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

    private function form(): ProviderDefinition
    {
        $provider = $this->route('provider');
        $form = is_string($provider) ? app(ProviderRegistry::class)->get($provider)?->appForm() : null;

        return $form ?? abort(404);
    }
}
