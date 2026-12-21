<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Sets or clears a tag's `#RRGGBB` colour (DES-0005 "Tags"). Audited as
 * `platform.tag.colour_changed`; a change that changes nothing records
 * nothing. The caller authorises `platform.tag.update`.
 */
class SetTagColour
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     * @param  string|null  $colour  `#RRGGBB`, or null for no colour
     *
     * @throws ValidationException keyed `colour`
     */
    public function handle(?User $actor, Tag $tag, ?string $colour): Tag
    {
        Validator::make(['colour' => $colour], [
            'colour' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ])->validate();

        $colour = $colour === null ? null : strtoupper($colour);

        return DB::transaction(function () use ($actor, $tag, $colour): Tag {
            $tag = Tag::query()->lockForUpdate()->findOrFail($tag->id);
            $before = $tag->colour;

            $tag->colour = $colour;

            if (! $tag->isDirty()) {
                return $tag;
            }

            $tag->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.tag.colour_changed',
                subject: $tag,
                before: ['colour' => $before],
                after: ['colour' => $colour],
                actorId: $actor?->id,
            ));

            return $tag;
        });
    }
}
