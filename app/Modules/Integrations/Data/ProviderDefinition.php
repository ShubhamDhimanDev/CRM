<?php

namespace App\Modules\Integrations\Data;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\OAuthProvider;
use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Enums\AuthType;

/**
 * One provider the install can connect to (DES-0004 "Contracts and
 * adapters", provider registry row), registered with
 * `Contracts\ProviderRegistry`.
 *
 * `capabilities` maps each consumer contract the provider serves to the
 * adapter class implementing it, for example
 * `PaymentGateway::class => StripePaymentGateway::class`; the registry tags
 * each adapter with its contract, so consumers resolve
 * `app()->tagged(PaymentGateway::class)` without importing Integrations
 * (DES-0004 I1).
 */
final readonly class ProviderDefinition
{
    /**
     * @param  string  $key  snake_case, at most 50 characters, for example `stripe`
     * @param  string  $label  Shown to administrators, for example "Stripe"
     * @param  string  $description  One sentence on what the connection is used for
     * @param  AuthType  $authType  How it is connected
     * @param  bool  $perUser  Whether each user connects their own account (a mailbox) rather than one install-wide connection
     * @param  list<ProviderField>  $fields  What the administrator enters in the connect form
     * @param  array<class-string, class-string>  $capabilities  Consumer contract => adapter class
     * @param  string|null  $module  The consumer module the adapters serve; they are unavailable while it is disabled (DES-0004 I6)
     * @param  class-string<ConnectionChecker>|null  $checker  Runs the cheap health check; null when the provider has none
     * @param  class-string<WebhookHandler>|null  $webhookHandler  Handles what the provider sends to `/webhooks/{key}`; null when it sends nothing
     * @param  list<ProviderField>  $appFields  What the administrator enters about the client's own developer app; for OAuth providers
     * @param  class-string<OAuthProvider>|null  $oauth  Runs the sign-in of an OAuth provider
     * @param  list<string>  $setupSteps  What the client does at the provider before connecting, in order
     * @param  string|null  $permission  Who may connect their own account; needed when `perUser`
     * @param  string|null  $ownPage  The route users connect their own account from, and return to
     * @param  string  $accountNoun  What an administrator chooses after the sign-in, in the singular
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public AuthType $authType = AuthType::ApiKey,
        public bool $perUser = false,
        public array $fields = [],
        public array $capabilities = [],
        public ?string $module = null,
        public ?string $checker = null,
        public ?string $webhookHandler = null,
        public array $appFields = [],
        public ?string $oauth = null,
        public array $setupSteps = [],
        public ?string $permission = null,
        public ?string $ownPage = null,
        public string $accountNoun = 'page',
    ) {}

    /**
     * The form for the client's developer app: the same rules and values as
     * a connect form, for `appFields`. Null when the provider needs no app.
     */
    public function appForm(): ?self
    {
        return $this->appFields === [] ? null : new self($this->key, $this->label, $this->description, $this->authType, fields: $this->appFields);
    }

    /**
     * Whether an administrator connects it with the connect form (keys or
     * settings, install-wide). OAuth and per-user providers connect through
     * their own flow (DES-0004 "OAuth flow").
     */
    public function connectsWithForm(): bool
    {
        return $this->authType !== AuthType::OAuth && ! $this->perUser;
    }

    public function field(string $key): ?ProviderField
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    /**
     * The fields stored encrypted in `credentials`.
     *
     * @return list<ProviderField>
     */
    public function secretFields(): array
    {
        return array_values(array_filter($this->fields, fn (ProviderField $field): bool => $field->secret));
    }

    /**
     * The fields stored in plain `settings`.
     *
     * @return list<ProviderField>
     */
    public function settingFields(): array
    {
        return array_values(array_filter($this->fields, fn (ProviderField $field): bool => ! $field->secret));
    }

    /**
     * @return list<string>
     */
    public function secretKeys(): array
    {
        return array_map(fn (ProviderField $field): string => $field->key, $this->secretFields());
    }

    /**
     * @return list<string>
     */
    public function settingKeys(): array
    {
        return array_map(fn (ProviderField $field): string => $field->key, $this->settingFields());
    }

    /**
     * The provider's own setting values from the given input: unknown keys
     * and blank values are left out.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, string>
     */
    public function settingValues(array $input): array
    {
        $values = [];

        foreach ($this->settingKeys() as $key) {
            $value = $input[$key] ?? null;

            if (is_string($value) && $value !== '') {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    /**
     * Validation rules for the `settings` and `credentials` of the connect
     * form (`$creating`) or the edit form. On edit a blank secret keeps the
     * stored value, so secrets are never required there.
     *
     * @return array<string, list<string>>
     */
    public function rules(bool $creating): array
    {
        $rules = [
            'settings' => ['nullable', 'array'],
            'credentials' => ['nullable', 'array'],
        ];

        foreach ($this->fields as $field) {
            $required = $field->required && ($creating || ! $field->secret);
            $rules[($field->secret ? 'credentials.' : 'settings.').$field->key] = [
                $required ? 'required' : 'nullable',
                'string',
                'max:'.ProviderField::MAX_LENGTH,
            ];
        }

        return $rules;
    }

    /**
     * Field labels for validation messages, keyed like the rules.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach ($this->fields as $field) {
            $attributes[($field->secret ? 'credentials.' : 'settings.').$field->key] = mb_strtolower($field->label);
        }

        return $attributes;
    }

    /**
     * The provider for the frontend; carries no connection data.
     *
     * @return array{key: string, label: string, description: string, authType: string, perUser: bool, connectsWithForm: bool, fields: list<array{key: string, label: string, secret: bool, required: bool, help: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'description' => $this->description,
            'authType' => $this->authType->value,
            'perUser' => $this->perUser,
            'connectsWithForm' => $this->connectsWithForm(),
            'fields' => array_map(fn (ProviderField $field): array => $field->toArray(), $this->fields),
        ];
    }
}
