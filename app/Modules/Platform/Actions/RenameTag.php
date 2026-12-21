<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\TagValidationRules;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Renames a tag of the shared vocabulary (DES-0005 "Tags"). The name is
 * tidied (trimmed, single spaces) and must stay unique by its lower-cased
 * form; a name another tag already has is refused (merge the tags
 * instead). A change of case only, such as `vip` to `VIP`, is allowed.
 * Audited as `platform.tag.renamed`; a rename that changes nothing records
 * nothing. The caller authorises `platform.tag.update`.
 */
class RenameTag
{
    use TagValidationRules;

    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     *
     * @throws ValidationException keyed `name`
     */
    public function handle(?User $actor, Tag $tag, string $name): Tag
    {
        $name = Tag::tidy($name);

        Validator::make(['name' => $name], ['name' => $this->tagNameRules()])->validate();

        return DB::transaction(function () use ($actor, $tag, $name): Tag {
            $tag = Tag::query()->lockForUpdate()->findOrFail($tag->id);

            $before = $tag->name;
            $tag->fill(['name' => $name, 'normalized_name' => Tag::normalize($name)]);

            if (! $tag->isDirty()) {
                return $tag;
            }

            try {
                $tag->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'name' => __('Another tag already has this name. Merge the tags instead.'),
                ]);
            }

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.tag.renamed',
                subject: $tag,
                before: ['name' => $before],
                after: ['name' => $tag->name],
                actorId: $actor?->id,
            ));

            return $tag;
        });
    }
}
