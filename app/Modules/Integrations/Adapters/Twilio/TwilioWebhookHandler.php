<?php

namespace App\Modules\Integrations\Adapters\Twilio;

use App\Modules\Activities\Actions\EndPhoneCall;
use App\Modules\Activities\Actions\RecordIncomingCall;
use App\Modules\Activities\Actions\SettleUnreportedCall;
use App\Modules\Activities\Data\Settings\PhoneSettings;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Communications\Actions\ReceiveCustomerText;
use App\Modules\Communications\Actions\RecordMessageDelivery;
use App\Modules\Communications\Data\IncomingText;
use App\Modules\Integrations\Contracts\AnswersWebhook;
use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Contracts\WebhookIgnored;
use App\Modules\Integrations\Data\WebhookEvent;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Integrations\Queries\ProviderAddresses;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Everything Twilio sends to the one webhook address (DES-0034): SMS and calls
 * of customers, and what became of the SMS and calls of the CRM. The latter
 * come to an address of the CRM's own making, whose `report` says which it is
 * and whose `reference` names the message or call.
 */
class TwilioWebhookHandler implements AnswersWebhook, WebhookHandler
{
    /**
     * An SMS of the CRM arrived, or did not.
     */
    public const string MESSAGE_REPORT = 'message';

    /**
     * Whether the second phone of a call was answered. A caller to the
     * business number and a user who calls a customer are the first.
     */
    public const string CALL_RESULT = 'call_result';

    /**
     * A call the CRM started is over.
     */
    public const string CALL_END = 'call_end';

    private const string MESSAGE_RECEIVED = 'message_received';

    private const string CALL_RECEIVED = 'call_received';

    /**
     * The parts of what Twilio sends that are stored. The rest, such as the
     * city of the caller, nobody needs.
     */
    private const array KEPT = [
        'MessageSid', 'MessageStatus', 'ErrorCode', 'From', 'Body', 'NumMedia', 'OptOutType',
        'CallSid', 'CallStatus', 'DialCallStatus', 'DialCallDuration',
    ];

    /**
     * The last states of an SMS and of a call.
     */
    private const array MESSAGE_ENDED = ['delivered', 'undelivered', 'failed'];

    private const array CALL_ENDED = ['completed', 'busy', 'failed', 'no-answer', 'canceled'];

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly ProviderAddresses $addresses,
        private readonly TwilioApi $api,
        private readonly Settings $settings,
        private readonly RecordMessageDelivery $recordDelivery,
        private readonly ReceiveCustomerText $receiveText,
        private readonly RecordIncomingCall $recordIncomingCall,
        private readonly EndPhoneCall $endPhoneCall,
        private readonly SettleUnreportedCall $settleUnreportedCall,
    ) {}

    /**
     * Twilio signs the address it called and the sorted values, with the auth
     * token. The address comes from `APP_URL`, because behind a proxy the
     * request shows another one.
     */
    public function verify(Request $request): bool
    {
        $token = $this->connections->forWebhook(TwilioApi::KEY)?->secrets()->get('auth_token');
        $signature = $request->header('X-Twilio-Signature');

        if ($token === null || ! is_string($signature)) {
            return false;
        }

        $query = $request->server('QUERY_STRING');
        $signed = $this->addresses->urlFor(TwilioApi::KEY).(is_string($query) && $query !== '' ? '?'.$query : '');
        $values = $this->values($request);
        ksort($values, SORT_STRING);

        foreach ($values as $key => $value) {
            $signed .= $key.$value;
        }

        return hash_equals(base64_encode(hash_hmac('sha1', $signed, $token, binary: true)), $signature);
    }

    public function events(Request $request): array
    {
        $values = $this->values($request);
        $type = $this->typeOf($request, $values);

        $id = match ($type) {
            self::MESSAGE_RECEIVED, self::MESSAGE_REPORT => $values['MessageSid'] ?? '',
            null => '',
            default => $values['CallSid'] ?? '',
        };

        if ($type === null || $id === '') {
            return [];
        }

        $payload = [...array_intersect_key($values, array_flip(self::KEPT)), 'reference' => $request->query->getString('reference')];

        return [new WebhookEvent("{$id}:{$type}", $type, $this->connections->forWebhook(TwilioApi::KEY), (string) json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE))];
    }

    public function headersToKeep(): array
    {
        return [];
    }

    /**
     * A caller is put through; anything else needs no answer.
     */
    public function answer(Request $request): Response
    {
        $values = $this->values($request);
        $settings = $this->settings->get(PhoneSettings::class);

        return response(match ($this->typeOf($request, $values)) {
            self::CALL_RECEIVED => $this->putThrough($settings),
            // Nobody picked up, so the caller of the business number is still there.
            self::CALL_RESULT => $request->query->getString('reference') === '' && $this->outcomeOf($values) !== CallOutcome::Connected
                ? $this->apology($settings)
                : Twiml::hangUp(),
            default => Twiml::nothing(),
        }, headers: ['Content-Type' => 'text/xml; charset=UTF-8']);
    }

    public function process(WebhookCall $call): void
    {
        /** @var array<string, string> $values Written by `events()` */
        $values = $call->json();

        match ($call->event_type) {
            self::MESSAGE_RECEIVED => $this->receiveText($call, $values),
            self::MESSAGE_REPORT => $this->reportMessage($values),
            self::CALL_RECEIVED => $this->receiveCall($call, $values),
            self::CALL_RESULT => $this->endPhoneCall->handle($this->phoneCall($call, $values), $this->outcomeOf($values), $this->secondsOf($values)),
            self::CALL_END => $this->settleUnreportedCall->handle($this->phoneCall($call, $values)),
            default => throw new WebhookIgnored('This is nothing the CRM uses.'),
        };
    }

    /**
     * Null for what the CRM has no use for, such as an SMS on its way.
     *
     * @param  array<string, string>  $values
     */
    private function typeOf(Request $request, array $values): ?string
    {
        $report = $request->query->getString('report');

        if ($report === self::MESSAGE_REPORT) {
            return in_array($values['MessageStatus'] ?? '', self::MESSAGE_ENDED, true) ? self::MESSAGE_REPORT : null;
        }

        if ($report === self::CALL_RESULT || $report === self::CALL_END) {
            return $report;
        }

        if (isset($values['MessageSid'])) {
            return array_key_exists('Body', $values) ? self::MESSAGE_RECEIVED : null;
        }

        return match (true) {
            ! isset($values['CallSid']) => null,
            in_array($values['CallStatus'] ?? '', self::CALL_ENDED, true) => self::CALL_END,
            default => self::CALL_RECEIVED,
        };
    }

    private function putThrough(PhoneSettings $settings): string
    {
        $resultUrl = $this->api->reportUrl(['report' => self::CALL_RESULT]);

        return $settings->forward_to === [] || $resultUrl === null || ! $this->connections->exists(TwilioApi::KEY)
            ? $this->apology($settings)
            : Twiml::connect($settings->forward_to, $resultUrl, $settings->ring_seconds);
    }

    private function apology(PhoneSettings $settings): string
    {
        return Twiml::say($settings->missed_message, $this->settings->get(RegionalSettings::class)->locale);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function receiveText(WebhookCall $call, array $values): void
    {
        $from = TwilioNumbers::number($values['From'] ?? null) ?? throw new WebhookIgnored('The SMS does not come from a phone number.');

        $this->receiveText->handle(new IncomingText(
            provider: TwilioApi::KEY,
            externalId: $values['MessageSid'] ?? '',
            from: $from,
            text: trim($values['Body'] ?? ''),
            receivedAt: $call->received_at,
            files: (int) ($values['NumMedia'] ?? 0),
            isOptOut: ($values['OptOutType'] ?? '') === 'STOP',
        ));
    }

    /**
     * @param  array<string, string>  $values
     */
    private function reportMessage(array $values): void
    {
        $code = $values['ErrorCode'] ?? '';
        $failure = ($values['MessageStatus'] ?? '') === 'delivered'
            ? null
            : TwilioErrors::reason($code) ?? __('The phone company did not deliver it.').($code === '' ? '' : " ({$code})");

        if (! $this->recordDelivery->handle($values['reference'] ?? '', $failure)) {
            throw new WebhookIgnored('This is not about a message of the CRM.');
        }
    }

    /**
     * @param  array<string, string>  $values
     */
    private function receiveCall(WebhookCall $call, array $values): void
    {
        $phoneCall = $this->phoneCall($call, $values);

        // Nobody is called, so no result will come.
        if ($this->settings->get(PhoneSettings::class)->forward_to === []) {
            $this->settleUnreportedCall->handle($phoneCall);
        }
    }

    /**
     * The call of a user by its reference. A customer's by Twilio's id, which
     * is added by whichever event is handled first.
     *
     * @param  array<string, string>  $values
     */
    private function phoneCall(WebhookCall $call, array $values): PhoneCall
    {
        $reference = $values['reference'] ?? '';

        if ($reference !== '') {
            return PhoneCall::query()->where('provider', TwilioApi::KEY)->where('direction', CallDirection::Outbound)->find((int) $reference)
                ?? throw new WebhookIgnored('This is not about a call of the CRM.');
        }

        $from = TwilioNumbers::number($values['From'] ?? null) ?? throw new WebhookIgnored('The caller hides their number.');

        return $this->recordIncomingCall->handle(TwilioApi::KEY, $values['CallSid'] ?? '', $from, $call->received_at);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function outcomeOf(array $values): CallOutcome
    {
        return match ($values['DialCallStatus'] ?? '') {
            'completed', 'answered' => CallOutcome::Connected,
            'busy' => CallOutcome::Busy,
            default => CallOutcome::NoAnswer,
        };
    }

    /**
     * @param  array<string, string>  $values
     */
    private function secondsOf(array $values): ?int
    {
        return isset($values['DialCallDuration']) ? (int) $values['DialCallDuration'] : null;
    }

    /**
     * From the raw body: the framework trims values and turns empty ones into
     * null, which breaks the signature.
     *
     * @return array<string, string>
     */
    private function values(Request $request): array
    {
        parse_str($request->getContent(), $values);

        return array_filter($values, fn (mixed $value, int|string $key): bool => is_string($value) && is_string($key), ARRAY_FILTER_USE_BOTH);
    }
}
