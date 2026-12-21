<?php

namespace App\Modules\Notifications\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * A browser's push subscription, as `PushSubscription.toJSON()` gives it:
 * `{endpoint, keys: {p256dh, auth}}`.
 *
 * The server later sends requests to the endpoint, so only the addresses of
 * the browsers' own push services are accepted (`services.web_push.hosts`);
 * anything else could point it at a private address.
 */
class StorePushSubscriptionRequest extends FormRequest
{
    private const int PUBLIC_KEY_BYTES = 65;

    private const int AUTH_TOKEN_BYTES = 16;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'endpoint' => ['bail', 'required', 'string', 'max:2048', 'url:https', $this->pushServiceRule()],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['bail', 'required', 'string', 'max:255', $this->keyRule(self::PUBLIC_KEY_BYTES)],
            'keys.auth' => ['bail', 'required', 'string', 'max:255', $this->keyRule(self::AUTH_TOKEN_BYTES)],
        ];
    }

    private function pushServiceRule(): Closure
    {
        return function (string $attribute, string $value, Closure $fail): void {
            $parts = parse_url($value);
            $host = Str::lower($parts['host'] ?? '');
            $isKnown = $parts !== false
                && ! isset($parts['user'])
                && ($parts['port'] ?? 443) === 443
                && Str::is(config()->array('services.web_push.hosts'), $host);

            if (! $isKnown) {
                $fail(__('This browser uses a push service the CRM does not know.'));
            }
        };
    }

    private function keyRule(int $bytes): Closure
    {
        return function (string $attribute, string $value, Closure $fail) use ($bytes): void {
            $key = base64_decode(strtr($value, '-_', '+/'), true);

            if ($key === false || strlen($key) !== $bytes) {
                $fail(__('The browser sent a key that cannot be used.'));
            }
        };
    }
}
