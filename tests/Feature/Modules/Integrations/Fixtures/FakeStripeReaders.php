<?php

namespace Tests\Feature\Modules\Integrations\Fixtures;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Stripe with one card reader, `tmr_1`, that answers as its documentation
 * says and keeps the payments it was given. Nothing is sent to Stripe.
 */
final class FakeStripeReaders
{
    /** @var array<string, array<string, mixed>> */
    public array $payments = [];

    /** @var array<string, mixed>|null What the reader does or did last */
    public ?array $action = null;

    /** @var list<array{0: string, 1: array<array-key, mixed>}> */
    public array $calls = [];

    /** @var array<string, array{0: int, 1: string}> The status and error code of calls that fail, by the end of their path */
    public array $errors = [];

    public static function start(): self
    {
        $stripe = new self;
        Http::fake(['api.stripe.com/*' => fn (Request $request): PromiseInterface => $stripe->answer($request)]);

        return $stripe;
    }

    /**
     * The customer holds a card to the reader and the bank says yes.
     */
    public function tapCard(): void
    {
        $id = $this->shown();
        $this->payments[$id] = [...$this->payments[$id], 'status' => 'succeeded', 'amount_received' => $this->payments[$id]['amount']];
        $this->action = [...(array) $this->action, 'status' => 'succeeded'];
    }

    public function fail(string $code, ?string $declineCode = null): void
    {
        $this->action = [
            ...(array) $this->action,
            'status' => 'failed',
            'failure_code' => $code,
            'failure_message' => 'Text of Stripe',
            'api_error' => $declineCode === null ? null : ['type' => 'card_error', 'code' => $code, 'decline_code' => $declineCode],
        ];
    }

    /**
     * The payment the reader has.
     */
    public function shown(): string
    {
        return $this->action['process_payment_intent']['payment_intent'];
    }

    /**
     * @return list<string>
     */
    public function paths(): array
    {
        return array_column($this->calls, 0);
    }

    private function answer(Request $request): PromiseInterface
    {
        $path = Str::after((string) parse_url($request->url(), PHP_URL_PATH), '/v1/');
        parse_str($request->body(), $sent);
        $this->calls[] = ["{$request->method()} {$path}", $sent];

        foreach ($this->errors as $end => [$status, $code]) {
            if (str_ends_with($path, $end)) {
                return Http::response(['error' => ['type' => 'invalid_request_error', 'code' => $code, 'message' => 'Text of Stripe']], $status);
            }
        }

        $id = explode('/', $path)[1] ?? '';

        return match (true) {
            $path === 'payment_intents' => $this->create($sent),
            str_ends_with($path, '/cancel') => $this->cancel($id),
            str_starts_with($path, 'payment_intents/') => Http::response($this->payments[$id]),
            str_ends_with($path, '/process_payment_intent') => $this->act([
                'type' => 'process_payment_intent',
                'process_payment_intent' => ['payment_intent' => $sent['payment_intent']],
                'status' => 'in_progress',
                'failure_code' => null,
                'failure_message' => null,
                'api_error' => null,
            ]),
            str_ends_with($path, '/cancel_action') => $this->act(null),
            $path === 'refunds' => Http::response(['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded']),
            $path === 'terminal/readers' => Http::response(['object' => 'list', 'has_more' => false, 'data' => [
                $this->reader(),
                ['id' => 'tmr_phone', 'object' => 'terminal.reader', 'device_type' => 'stripe_m2', 'label' => 'Needs a phone', 'status' => null, 'action' => null],
            ]]),
            default => Http::response($this->reader()),
        };
    }

    /**
     * @param  array<array-key, mixed>  $sent
     */
    private function create(array $sent): PromiseInterface
    {
        $id = 'pi_'.(count($this->payments) + 1);
        $this->payments[$id] = ['id' => $id, 'object' => 'payment_intent', 'amount' => (int) $sent['amount'], 'amount_received' => 0, 'currency' => $sent['currency'], 'status' => 'requires_payment_method'];

        return Http::response($this->payments[$id]);
    }

    private function cancel(string $id): PromiseInterface
    {
        if ($this->payments[$id]['status'] !== 'requires_payment_method') {
            return Http::response(['error' => ['type' => 'invalid_request_error', 'code' => 'payment_intent_unexpected_state']], 400);
        }

        $this->payments[$id]['status'] = 'canceled';

        return Http::response($this->payments[$id]);
    }

    /**
     * @param  array<string, mixed>|null  $action
     */
    private function act(?array $action): PromiseInterface
    {
        $this->action = $action;

        return Http::response($this->reader());
    }

    /**
     * @return array<string, mixed>
     */
    private function reader(): array
    {
        return ['id' => 'tmr_1', 'object' => 'terminal.reader', 'device_type' => 'stripe_s700', 'label' => 'S700', 'status' => 'online', 'action' => $this->action];
    }
}
