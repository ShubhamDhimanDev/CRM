<?php

namespace App\Modules\Integrations\Adapters\Messenger;

use App\Modules\Communications\Contracts\ChatFailed;
use App\Modules\Communications\Contracts\ChatProvider;
use App\Modules\Communications\Data\ChatFile;
use App\Modules\Communications\Data\OutgoingChatMessage;
use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Adapters\Meta\MetaTokenApi;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use ArrayObject;
use finfo;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Facebook Messenger, through the client's own Meta app and Facebook page
 * (#15, DES-0041). Customers write from the page, from an ad, or from the
 * Chat button of the business on Google Search and Maps.
 *
 * Meta has no approved texts for Messenger: 24 hours after the customer's last
 * message the business has to wait for the next one.
 */
class MessengerChats implements ChatProvider
{
    public const string KEY = 'messenger';

    public const string LABEL = 'Messenger';

    /**
     * The longest text Messenger takes.
     */
    private const int TEXT_MAX = 2000;

    /**
     * Files are only fetched from Meta, whatever address a message names.
     */
    private const array FILE_HOSTS = ['fbsbx.com', 'fbcdn.net'];

    /**
     * Too many calls for a moment, or trouble at Meta: sent again later.
     */
    private const array TEMPORARY = ['2', '4', '17', '32', '613'];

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
            new ProviderField('page_id', 'Page ID', help: 'On your Facebook page under About, Page transparency. A long number.'),
            new ProviderField('access_token', 'Page access token', secret: true, help: 'In the Meta app under Messenger, API settings: add the page and generate a token.'),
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
            'Open your business app on developers.facebook.com and add Messenger to it. Meta reviews the app before strangers can write to it: ask for pages_messaging and pages_manage_metadata, and for Business Asset User Profile Access, which gives the names of customers.',
            'Under Messenger, API settings, add your Facebook page and generate its token. Fill in the fields below, make up a verify token, and connect.',
            'In the same place enter the webhook address below with the same verify token. If this app already sends leads of Facebook ads to the CRM, keep the address it has: messages arrive there too.',
            'Subscribe the page to messages, messaging_postbacks, messaging_referrals, message_deliveries and message_reads.',
            'To get messages from your Google listing, open your Business Profile on Google, choose Edit profile, Contact, Chat, and enter https://m.me/ followed by the name of your page. Google also takes your WhatsApp or SMS number there. It does not offer this in every country.',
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
        return $this->connections->for(self::KEY)?->setting('page_id');
    }

    public function textMax(): int
    {
        return self::TEXT_MAX;
    }

    public function hasTemplates(): bool
    {
        return false;
    }

    public function templates(): array
    {
        return [];
    }

    public function send(OutgoingChatMessage $message): string
    {
        $connection = $this->connection();

        if ($message->text === null || $message->customerId === null) {
            throw new ChatFailed(__('Messenger takes only a text to a customer who wrote before.'));
        }

        try {
            $id = $this->api->post($connection, $connection->setting('page_id').'/messages', [
                'recipient' => ['id' => $message->customerId],
                'messaging_type' => 'RESPONSE',
                'message' => ['text' => $message->text],
            ])->json('message_id');
        } catch (IntegrationRequestFailed $exception) {
            throw $this->sendingFailed($exception);
        }

        if (! is_string($id) || $id === '') {
            throw new ChatFailed(__('Messenger gave no clear answer.'), isOutcomeUnknown: true);
        }

        return $id;
    }

    /**
     * @param  string  $fileId  The address of the file at Meta, which works for a while
     */
    public function file(string $fileId, int $maxBytes): ChatFile
    {
        $connection = $this->connection();

        if (! self::isOfMeta($fileId)) {
            throw new ChatFailed(__('Messenger did not give the file.'));
        }

        // Filled when the download is stopped for its size.
        $tooLarge = new ArrayObject;

        try {
            $contents = $this->callProvider->handle(
                $connection,
                '',
                fn (PendingRequest $http): Response => $http
                    ->accept('*/*')
                    ->timeout(60)
                    ->withoutRedirecting()
                    ->withOptions(['progress' => function (int $total, int $loaded) use ($maxBytes, $tooLarge): void {
                        // Messenger does not say how large a file is.
                        if (max($total, $loaded) > $maxBytes) {
                            $tooLarge->append(max($total, $loaded));

                            throw new RuntimeException('The download is stopped.');
                        }
                    }])
                    ->get($fileId),
            )->body();
        } catch (IntegrationRequestFailed $exception) {
            throw $tooLarge->count() > 0
                ? $this->tooLarge($maxBytes)
                : new ChatFailed(__('Messenger did not give the file.'), canRetry: $exception->isOutage());
        }

        if (strlen($contents) > $maxBytes) {
            throw $this->tooLarge($maxBytes);
        }

        // Messenger does not say what kind of file it is either.
        $type = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        return new ChatFile($contents, is_string($type) ? $type : null);
    }

    /**
     * What the customer calls themself; null when Meta does not say, for
     * example because the app was not reviewed for it.
     */
    public function profileName(string $customerId): ?string
    {
        $connection = $this->connections->forWebhook(self::KEY);

        if ($connection === null || ! ctype_digit($customerId)) {
            return null;
        }

        try {
            $profile = $this->api->get($connection, $customerId, ['fields' => 'first_name,last_name'])->json();
        } catch (IntegrationRequestFailed) {
            return null;
        }

        $names = array_filter([$profile['first_name'] ?? null, $profile['last_name'] ?? null], is_string(...));
        $name = trim(implode(' ', $names));

        return $name === '' ? null : mb_substr($name, 0, 255);
    }

    public static function isOfMeta(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && is_string($host)
            && array_any(self::FILE_HOSTS, fn (string $allowed): bool => str_ends_with(strtolower($host), '.'.$allowed));
    }

    private function tooLarge(int $maxBytes): ChatFailed
    {
        return new ChatFailed(__('The file is larger than :size MB. Look at it on the phone.', ['size' => intdiv($maxBytes, 1024 * 1024)]));
    }

    /**
     * @throws ChatFailed
     */
    private function connection(): IntegrationConnection
    {
        return $this->connections->for(self::KEY) ?? throw new ChatFailed(__('Messenger is not connected.'), canRetry: true);
    }

    /**
     * No answer, or one of a broken server, leaves open whether the message
     * went out. An answer with an error code of Meta means it did not.
     */
    private function sendingFailed(IntegrationRequestFailed $exception): ChatFailed
    {
        $code = $exception->errorCode;

        if ($exception->status === null || ($exception->status >= 500 && $code === null)) {
            return new ChatFailed(__('Messenger gave no clear answer.'), isOutcomeUnknown: true);
        }

        return new ChatFailed(
            match ($code) {
                '10' => __('Meta did not allow it. The customer last wrote more than 24 hours ago, or the token lacks pages_messaging.'),
                '551', '1545041' => __('The customer cannot get messages from you right now.'),
                '190' => __('Meta does not accept the page token any more. Connect Messenger again.'),
                '368' => __('Meta has restricted the page. Look at its status on Facebook.'),
                null => __('Messenger did not take the message.'),
                default => __('Messenger did not take the message (error :code).', ['code' => $code]),
            },
            canRetry: $exception->isOutage() || in_array($code, self::TEMPORARY, true),
            retryAfter: $exception->retryAfter,
        );
    }
}
