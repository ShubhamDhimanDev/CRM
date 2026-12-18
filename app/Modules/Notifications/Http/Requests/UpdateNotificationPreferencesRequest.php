<?php

namespace App\Modules\Notifications\Http\Requests;

use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Enums\NotificationChannel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The signed-in user's own mail and push choices: a list of
 * `{type, channel, enabled}`. Only types of enabled modules and channels
 * the type lets users choose are accepted, and the list holds at most one
 * entry per such type and channel.
 */
class UpdateNotificationPreferencesRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array', 'list', 'max:'.$this->choosableCount()],
            'preferences.*' => ['required', 'array:type,channel,enabled'],
            'preferences.*.type' => ['required', 'string', Rule::in(array_keys($this->types()->active()))],
            'preferences.*.channel' => ['required', 'string', Rule::enum(NotificationChannel::class)->only(NotificationChannel::userConfigurable())],
            'preferences.*.enabled' => ['required', 'boolean'],
        ];
    }

    /**
     * Each channel must be one the type lets users switch.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var list<array{type: string, channel: string}> $preferences */
                $preferences = $this->input('preferences');

                foreach ($preferences as $index => $preference) {
                    if (! $this->types()->get($preference['type'])?->isConfigurable(NotificationChannel::from($preference['channel']))) {
                        $validator->errors()->add("preferences.{$index}.channel", __('This channel cannot be changed for this notification.'));
                    }
                }
            },
        ];
    }

    /**
     * The validated choices.
     *
     * @return list<array{type: string, channel: NotificationChannel, enabled: bool}>
     */
    public function choices(): array
    {
        /** @var list<array{type: string, channel: string, enabled: bool|int|string}> $preferences */
        $preferences = $this->validated('preferences');

        return array_map(fn (array $preference): array => [
            'type' => $preference['type'],
            'channel' => NotificationChannel::from($preference['channel']),
            'enabled' => filter_var($preference['enabled'], FILTER_VALIDATE_BOOLEAN),
        ], $preferences);
    }

    /**
     * How many type and channel pairs the user can choose: the longest
     * sensible list.
     */
    private function choosableCount(): int
    {
        $count = 0;

        foreach ($this->types()->active() as $type) {
            foreach ($type->channels as $channel) {
                $count += $type->isConfigurable($channel) ? 1 : 0;
            }
        }

        return $count;
    }

    private function types(): NotificationTypeRegistry
    {
        return app(NotificationTypeRegistry::class);
    }
}
