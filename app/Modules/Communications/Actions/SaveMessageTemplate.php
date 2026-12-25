<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\MessageTemplate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Writes the text of a customer message for one channel (DES-0008
 * "Templates and merge fields", #53). Audited through `RecordsAudit`.
 */
class SaveMessageTemplate
{
    public const string PERMISSION = 'communications.template.update';

    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly MessageTemplateRules $rules,
    ) {}

    /**
     * @param  User|null  $actor  Null for system work such as a pack
     * @param  string  $key  A registered template
     * @param  string|null  $subject  Email only
     *
     * @throws AuthorizationException when the actor may not edit templates
     * @throws InvalidArgumentException when no module registered the key, or not for this channel
     * @throws ValidationException keyed `name`, `subject` or `body`
     */
    public function handle(?User $actor, string $key, ChannelType $channel, string $name, ?string $subject, string $body, bool $isActive = true): MessageTemplate
    {
        if ($actor !== null) {
            Gate::forUser($actor)->authorize(self::PERMISSION);
        }

        $template = $this->templates->get($key);

        if (! in_array($channel, $template->channels, true)) {
            throw new InvalidArgumentException("Template [{$key}] is not sent by {$channel->value}.");
        }

        $values = [
            'name' => $this->rules->name($name),
            'subject' => $this->rules->subject($template, $channel, $subject),
            'body' => $this->rules->body($template, $channel, $body),
            'is_active' => $isActive,
        ];

        return DB::transaction(function () use ($actor, $key, $channel, $values): MessageTemplate {
            $text = MessageTemplate::query()->where('key', $key)->where('channel', $channel)->lockForUpdate()->first()
                ?? new MessageTemplate(['key' => $key, 'channel' => $channel]);
            $text->fill($values);

            if ($text->isDirty()) {
                $text->updated_by = $actor?->id;
                $text->save();
            }

            return $text;
        });
    }
}
