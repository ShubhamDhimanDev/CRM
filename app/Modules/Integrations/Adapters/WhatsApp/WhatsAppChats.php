<?php

namespace App\Modules\Integrations\Adapters\WhatsApp;

use App\Modules\Communications\Contracts\ChatFailed;
use App\Modules\Communications\Contracts\ChatProvider;
use App\Modules\Communications\Data\ChatFile;
use App\Modules\Communications\Data\ChatTemplate;
use App\Modules\Communications\Data\OutgoingChatMessage;
use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Adapters\Meta\MetaTokenApi;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * WhatsApp Business, through Meta's Cloud API (#11, DES-0036): the client's
 * own Meta app, number and token.
 */
class WhatsAppChats implements ChatProvider
{
    public const string KEY = 'whatsapp';

    public const string LABEL = 'WhatsApp';

    /**
     * The longest text WhatsApp takes.
     */
    private const int TEXT_MAX = 4096;

    /**
     * How many pages of 100 templates are read.
     */
    private const int TEMPLATE_PAGES = 5;

    /**
     * Files are only fetched from Meta, whatever address its answer names:
     * the token goes along.
     */
    private const array FILE_HOSTS = ['fbsbx.com', 'facebook.com', 'fbcdn.net', 'whatsapp.net'];

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly MetaTokenApi $api,
        private readonly CallProvider $callProvider,
    ) {}

    /**
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('phone_number_id', 'Phone number ID', help: 'In the Meta app under WhatsApp, API Setup. A long number, not the phone number itself.'),
            new ProviderField('business_account_id', 'WhatsApp Business Account ID', help: 'On the same page.'),
            new ProviderField('access_token', 'Access token', secret: true, help: 'The permanent token of a system user. The token on the API Setup page only lasts a day.'),
            new ProviderField('app_secret', 'App secret', secret: true, help: 'In the Meta app under App settings, Basic.'),
            new ProviderField('webhook_verify_token', 'Verify token of the webhook', secret: true, help: 'Any long text you make up. Enter the same one at Meta.'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Open developers.facebook.com, create a business app and add WhatsApp to it. The number must not be in use in the WhatsApp phone app, unless Meta offers to use both.',
            'In the Business settings, create a system user, give it the app and the WhatsApp account, and make a token with whatsapp_business_messaging and whatsapp_business_management.',
            'Fill in the fields below, make up a verify token, and connect.',
            'In the Meta app under WhatsApp, Configuration, enter the webhook address below with the same verify token, and subscribe to "messages".',
            'Meta charges for template messages, and for answers beyond a free number a month. Add a payment method in the WhatsApp Manager, and look up the prices there.',
        ];
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return self::LABEL;
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists(self::KEY);
    }

    public function accountId(): ?string
    {
        return $this->connections->for(self::KEY)?->setting('phone_number_id');
    }

    public function textMax(): int
    {
        return self::TEXT_MAX;
    }

    public function hasTemplates(): bool
    {
        return true;
    }

    public function send(OutgoingChatMessage $message): string
    {
        $connection = $this->connection();

        try {
            $id = $this->api->post($connection, $connection->setting('phone_number_id').'/messages', $this->body($message))->json('messages.0.id');
        } catch (IntegrationRequestFailed $exception) {
            throw $this->sendingFailed($exception);
        }

        if (! is_string($id) || $id === '') {
            throw new ChatFailed(__('WhatsApp gave no clear answer.'), isOutcomeUnknown: true);
        }

        return $id;
    }

    public function templates(): array
    {
        $connection = $this->connection();
        $parameters = ['status' => 'APPROVED', 'fields' => 'name,language,components', 'limit' => '100'];
        $templates = [];

        for ($page = 0; $page < self::TEMPLATE_PAGES; $page++) {
            try {
                $answer = $this->api->get($connection, $connection->setting('business_account_id').'/message_templates', $parameters, userIsWaiting: true);
            } catch (IntegrationRequestFailed) {
                throw new ChatFailed(__('The templates could not be read from WhatsApp.'), canRetry: true);
            }

            foreach (is_array($answer->json('data')) ? $answer->json('data') : [] as $given) {
                $template = is_array($given) ? $this->template($given) : null;

                if ($template !== null) {
                    $templates[] = $template;
                }
            }

            $after = $answer->json('paging.cursors.after');

            if (! is_string($after) || $answer->json('paging.next') === null) {
                break;
            }

            $parameters['after'] = $after;
        }

        return $templates;
    }

    public function file(string $fileId, int $maxBytes): ChatFile
    {
        $connection = $this->connection();

        try {
            $about = $this->api->get($connection, $fileId, ['phone_number_id' => (string) $connection->setting('phone_number_id')]);
            $url = $about->json('url');
            $size = $about->json('file_size');

            if (is_numeric($size) && (int) $size > $maxBytes) {
                throw $this->tooLarge($maxBytes);
            }

            if (! is_string($url) || ! $this->isOfMeta($url)) {
                throw new ChatFailed(__('WhatsApp did not give the file.'));
            }

            $contents = $this->callProvider->handle(
                $connection,
                '',
                fn (PendingRequest $http): Response => $http
                    ->withToken((string) $connection->secrets()->get('access_token'))
                    ->accept('*/*')
                    ->timeout(60)
                    ->withoutRedirecting()
                    ->get($url),
            )->body();
        } catch (IntegrationRequestFailed $exception) {
            throw new ChatFailed(__('WhatsApp did not give the file.'), canRetry: $exception->isOutage() || $exception->isUnauthorized());
        }

        if (strlen($contents) > $maxBytes) {
            throw $this->tooLarge($maxBytes);
        }

        return new ChatFile($contents);
    }

    private function tooLarge(int $maxBytes): ChatFailed
    {
        return new ChatFailed(__('The file is larger than :size MB. Look at it on the phone.', ['size' => intdiv($maxBytes, 1024 * 1024)]));
    }

    private function isOfMeta(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && is_string($host)
            && array_any(self::FILE_HOSTS, fn (string $allowed): bool => str_ends_with(strtolower($host), '.'.$allowed));
    }

    /**
     * @throws ChatFailed
     */
    private function connection(): IntegrationConnection
    {
        return $this->connections->for(self::KEY) ?? throw new ChatFailed(__('WhatsApp is not connected.'), canRetry: true);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(OutgoingChatMessage $message): array
    {
        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            // A customer who hides their number is reached by their id.
            ...($message->phone !== null ? ['to' => ltrim($message->phone, '+')] : ['recipient' => (string) $message->customerId]),
            'biz_opaque_callback_data' => $message->reference,
        ];

        if ($message->template === null) {
            return [...$body, 'type' => 'text', 'text' => ['body' => (string) $message->text, 'preview_url' => false]];
        }

        $values = array_map(fn (string $value): array => ['type' => 'text', 'text' => $value], $message->template['values']);

        return [...$body, 'type' => 'template', 'template' => [
            'name' => $message->template['name'],
            'language' => ['code' => $message->template['language']],
            ...($values === [] ? [] : ['components' => [['type' => 'body', 'parameters' => $values]]]),
        ]];
    }

    /**
     * No answer, or one of a broken server, leaves open whether the message
     * went out. An answer with an error code of WhatsApp means it did not.
     */
    private function sendingFailed(IntegrationRequestFailed $exception): ChatFailed
    {
        $isClear = $exception->status !== null && ($exception->status < 500 || $exception->errorCode !== null);

        if (! $isClear) {
            return new ChatFailed(__('WhatsApp gave no clear answer.'), isOutcomeUnknown: true);
        }

        return new ChatFailed(
            WhatsAppErrors::message($exception->errorCode),
            canRetry: $exception->isOutage() || WhatsAppErrors::isTemporary($exception->errorCode),
            retryAfter: $exception->retryAfter,
        );
    }

    /**
     * A template the CRM can fill in: a text with numbered places. Null for
     * one that also needs a picture, a file or a value elsewhere.
     *
     * @param  array<array-key, mixed>  $given
     */
    private function template(array $given): ?ChatTemplate
    {
        $name = $given['name'] ?? null;
        $language = $given['language'] ?? null;
        $body = null;

        foreach (is_array($given['components'] ?? null) ? $given['components'] : [] as $component) {
            if (! is_array($component)) {
                continue;
            }

            $text = is_string($component['text'] ?? null) ? $component['text'] : '';
            $canBeSent = match ($component['type'] ?? null) {
                'BODY' => true,
                'HEADER' => ($component['format'] ?? 'TEXT') === 'TEXT' && ! str_contains($text, '{{'),
                'FOOTER' => true,
                'BUTTONS' => $this->hasPlainButtons($component['buttons'] ?? null),
                default => false,
            };

            if (! $canBeSent) {
                return null;
            }

            if ($component['type'] === 'BODY') {
                $body = $text;
            }
        }

        if (! is_string($name) || ! is_string($language) || $body === null || $body === '') {
            return null;
        }

        preg_match_all('/\{\{([^}]*)\}\}/', $body, $found);
        $places = array_values(array_unique($found[1]));
        sort($places, SORT_NATURAL);
        $count = count($places);

        return $places === array_map(strval(...), $count === 0 ? [] : range(1, $count)) ? new ChatTemplate($name, $language, $body, $count) : null;
    }

    private function hasPlainButtons(mixed $buttons): bool
    {
        return is_array($buttons) && array_all($buttons, fn (mixed $button): bool => is_array($button)
            && in_array($button['type'] ?? null, ['QUICK_REPLY', 'PHONE_NUMBER', 'URL'], true)
            && ! str_contains(is_string($button['url'] ?? null) ? $button['url'] : '', '{{'));
    }
}
