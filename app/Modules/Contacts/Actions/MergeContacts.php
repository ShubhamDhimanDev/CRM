<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Data\MergeChoices;
use App\Modules\Contacts\Enums\MergeSide;
use App\Modules\Contacts\Events\ContactsMerged;
use App\Modules\Contacts\Events\ContactUpdated;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Actions\SyncRecordTags;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes two contacts one (DES-0007 "Duplicates and merge", #16, K6).
 *
 * In one transaction the survivor gets the chosen values, the custom field
 * values it has none of and the other's tags, and every registered
 * `ContactMergeParticipant` moves its records. The merged contact keeps
 * `merged_into_id` and is soft-deleted, and contacts merged into it before
 * now point to the survivor, so every old link leads there directly.
 *
 * Audited as `contacts.contact.merged` on the survivor, with the values both
 * had. `ContactsMerged` is dispatched after commit. The caller authorises
 * `merge` on both contacts.
 */
class MergeContacts
{
    public const string AUDIT_EVENT = Contact::ALIAS.'.merged';

    public function __construct(
        private readonly ContactAttributes $attributes,
        private readonly ContactMergeParticipants $participants,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @return Contact The survivor
     *
     * @throws ValidationException keyed `contact`, `fields.name` or `custom_fields.<key>`
     */
    public function handle(?User $actor, Contact $survivor, Contact $merged, MergeChoices $choices = new MergeChoices): Contact
    {
        if ($survivor->id === $merged->id) {
            throw ValidationException::withMessages(['contact' => __('Choose two different contacts.')]);
        }

        return DB::transaction(function () use ($actor, $survivor, $merged, $choices): Contact {
            // In id order, so that two merges of the same contacts cannot wait for each other.
            $contacts = Contact::query()->whereKey([$survivor->id, $merged->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $survivor = $contacts->get($survivor->id);
            $merged = $contacts->get($merged->id);

            if ($survivor === null || $merged === null || $survivor->isErased() || $merged->isErased()) {
                throw ValidationException::withMessages(['contact' => __('One of the contacts was merged or deleted meanwhile.')]);
            }

            $before = ['survivor' => $this->snapshot($survivor), 'merged' => $this->snapshot($merged)];

            $this->mergeFields($survivor, $merged, $choices);
            $skippedFields = $this->mergeCustomFields($survivor, $merged, $choices, $actor);
            $this->mergeTags($survivor, $merged, $actor);

            $moved = [];

            foreach ($this->participants->all() as $participant) {
                $moved[$participant->label()] = $participant->count($merged);
                $participant->move($merged, $survivor, $actor);
            }

            Contact::withTrashed()->where('merged_into_id', $merged->id)->toBase()->update(['merged_into_id' => $survivor->id]);
            $merged->merged_into_id = $survivor->id;
            $merged->save();
            $merged->delete();

            $this->recordAudit->handle(new AuditEntry(
                event: self::AUDIT_EVENT,
                subject: $survivor,
                before: $before,
                after: ['survivor' => $this->snapshot($survivor)],
                context: array_filter([
                    'merged_contact_id' => $merged->id,
                    'moved' => $moved,
                    'skipped_custom_fields' => $skippedFields,
                ]),
                actorId: $actor?->id,
            ));

            DB::afterCommit(fn () => ContactsMerged::dispatch($survivor->id, $merged->id));

            return $survivor;
        });
    }

    private function mergeFields(Contact $survivor, Contact $merged, MergeChoices $choices): void
    {
        $takesPhone = false;
        $phoneNumber = $survivor->phone_e164;

        foreach (MergeChoices::FIELDS as $field => $columns) {
            // A country alone is no address.
            $valueColumns = array_diff($columns, ['country_code']);
            $isEmpty = array_all($valueColumns, fn (string $column): bool => in_array($survivor->getAttribute($column), [null, ''], true));

            if (! $this->takesMerged($choices->fields[$field] ?? null, $isEmpty)) {
                continue;
            }

            foreach ($columns as $column) {
                $survivor->setAttribute($column, $merged->getAttribute($column));
            }

            $takesPhone = $takesPhone || $field === 'phone';
        }

        $this->attributes->derive($survivor);
        $phoneNumber = $takesPhone ? $merged->phone_e164 : $phoneNumber;

        // A local number may mean another one in the country of the kept address.
        if ($phoneNumber !== null && $survivor->phone_e164 !== $phoneNumber) {
            $survivor->phone = $phoneNumber;
            $this->attributes->derive($survivor);
        }

        if ($survivor->display_name === '') {
            throw ValidationException::withMessages(['fields.name' => __('Keep a name, an email or a phone number.')]);
        }

        if ($survivor->isDirty()) {
            $survivor->save();
            DB::afterCommit(fn () => ContactUpdated::dispatch($survivor->id));
        }
    }

    /**
     * A chosen value that the field no longer accepts, such as an archived
     * option, is refused; one that would only have filled a gap is left out.
     *
     * @return list<string> The keys left out
     *
     * @throws ValidationException keyed `custom_fields.<key>`
     */
    private function mergeCustomFields(Contact $survivor, Contact $merged, MergeChoices $choices, ?User $actor): array
    {
        $current = $survivor->customFields();
        $values = [];

        foreach ($merged->customFields() as $key => $value) {
            $isEmpty = in_array($current[$key] ?? null, [null, '', []], true);

            if ($this->takesMerged($choices->customFields[$key] ?? null, $isEmpty)) {
                $values[$key] = $value;
            }
        }

        if ($values === []) {
            return [];
        }

        try {
            $survivor->saveCustomFields($values, $actor, requiresAll: false);

            return [];
        } catch (ValidationException $exception) {
            $refused = [];

            foreach (array_keys($exception->errors()) as $errorKey) {
                $refused[] = explode('.', $errorKey)[1] ?? $errorKey;
            }

            $refused = array_values(array_unique($refused));

            if (array_intersect($refused, array_keys($choices->customFields)) !== []) {
                throw $exception;
            }

            $survivor->saveCustomFields(array_diff_key($values, array_flip($refused)), $actor, requiresAll: false);

            return $refused;
        }
    }

    private function mergeTags(Contact $survivor, Contact $merged, ?User $actor): void
    {
        $names = array_values($merged->tags()->get()->map(fn (Tag $tag): string => $tag->name)->all());

        foreach (array_chunk($names, SyncRecordTags::MAX_NAMES) as $chunk) {
            $survivor->attachTags($chunk, $actor);
        }
    }

    private function takesMerged(?MergeSide $choice, bool $isSurvivorEmpty): bool
    {
        return $choice === null ? $isSurvivorEmpty : $choice === MergeSide::Merged;
    }

    /**
     * Everything a merge can change, for the audit log.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            ...$contact->only(array_merge(...array_values(MergeChoices::FIELDS))),
            'custom_fields' => $contact->customFields(),
            'tags' => $contact->tags()->get()->map(fn (Tag $tag): string => $tag->name)->values()->all(),
        ];
    }
}
