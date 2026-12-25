<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\MessageTemplate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Switches the text of a customer message on or off. While it is off the CRM
 * does not send that message. Audited through `RecordsAudit`.
 */
class SetMessageTemplateActive
{
    /**
     * @throws AuthorizationException when the actor may not edit templates
     * @throws ModelNotFoundException when the message has no text yet
     */
    public function handle(User $actor, string $key, ChannelType $channel, bool $isActive): MessageTemplate
    {
        Gate::forUser($actor)->authorize(SaveMessageTemplate::PERMISSION);

        return DB::transaction(function () use ($actor, $key, $channel, $isActive): MessageTemplate {
            $text = MessageTemplate::query()->where('key', $key)->where('channel', $channel)->lockForUpdate()->firstOrFail();

            if ($text->is_active !== $isActive) {
                $text->update(['is_active' => $isActive, 'updated_by' => $actor->id]);
            }

            return $text;
        });
    }
}
