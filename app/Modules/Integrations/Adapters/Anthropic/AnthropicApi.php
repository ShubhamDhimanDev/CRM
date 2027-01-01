<?php

namespace App\Modules\Integrations\Adapters\Anthropic;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Calls the Claude API of Anthropic with the key of a connection (DES-0045).
 */
class AnthropicApi
{
    public const string KEY = 'anthropic';

    public const string LABEL = 'Claude (Anthropic)';

    public const string BASE_URL = 'https://api.anthropic.com';

    public const string MODEL = 'claude-opus-5-6';

    private const string VERSION = '2026-10-21';

    /**
     * Another model answers when a safety filter stops the first by mistake.
     */
    private const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /**
     * Below the 60 seconds after which web servers usually give up on a page.
     */
    private const int TIMEOUT = 50;

    /**
     * Thinking counts too. The texts themselves are a few hundred.
     */
    private const int MAX_TOKENS = 8000;

    public function __construct(private readonly CallProvider $callProvider) {}

    /**
     * @return array<array-key, mixed> The message, which can also be a refusal
     *
     * @throws IntegrationRequestFailed
     */
    public function message(IntegrationConnection $connection, string $instructions, string $material): array
    {
        $message = $this->callProvider->handle(
            $connection,
            self::BASE_URL,
            fn (PendingRequest $http): Response => $this->signedIn($http, $connection)
                ->withHeaders(['anthropic-beta' => self::FALLBACK_BETA])
                ->timeout(self::TIMEOUT)
                ->post('/v1/messages', [
                    'model' => self::MODEL,
                    'max_tokens' => self::MAX_TOKENS,
                    // Somebody waits, and the task is a small one.
                    'output_config' => ['effort' => 'low'],
                    'fallbacks' => 'default',
                    'system' => $instructions,
                    'messages' => [['role' => 'user', 'content' => $material]],
                ]),
            errorCode: $this->errorCode(...),
        )->json();

        return is_array($message) ? $message : [];
    }

    /**
     * Whether the key works and may use the model, which costs nothing to ask.
     *
     * @throws IntegrationRequestFailed
     */
    public function checkModel(IntegrationConnection $connection): void
    {
        $this->callProvider->handle(
            $connection,
            self::BASE_URL,
            fn (PendingRequest $http): Response => $this->signedIn($http, $connection)->get('/v1/models/'.self::MODEL),
            errorCode: $this->errorCode(...),
        );
    }

    /**
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('api_key', 'API key', secret: true, help: 'In the Claude Console under API keys. It starts with sk-ant-.'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Connecting means sharing customer data: when somebody asks for a summary or a draft, the notes, emails and chat messages of that deal or conversation go to Anthropic in the USA. Say so in your privacy policy first.',
            'Open an account in the Claude Console at platform.claude.com and buy credit. This is separate from a Claude subscription. Anthropic charges for each summary and draft.',
            'Set a monthly spend limit there, so that costs cannot run away.',
            'The model the CRM uses needs an account where Anthropic may keep requests for 30 days. This is the case unless you agreed on zero data retention.',
            'Create an API key for one workspace and enter it below.',
            'After connecting, look at Admin, AI help: there you choose what it is used for and describe your business.',
        ];
    }

    private function signedIn(PendingRequest $http, IntegrationConnection $connection): PendingRequest
    {
        return $http->withHeaders(['x-api-key' => (string) $connection->secrets()->get('api_key'), 'anthropic-version' => self::VERSION]);
    }

    private function errorCode(Response $response): ?string
    {
        $type = $response->json('error.type');

        return is_string($type) ? $type : null;
    }
}
