<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Contacts\Contracts\PhoneNormalizer;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\FormFields;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Leads\Queries\FormFinder;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Keeps what a visitor typed in a form they have not sent (DES-0021
 * "Unfinished forms", #4), as one `draft` submission per visit, for as long
 * as they may still finish it. `TakeInUnfinishedForms` makes a lead of it.
 *
 * Only when the form asks for it and the visitor ticked the box, and only
 * with an email address or phone number to reach them at. Only the fields of
 * the form and how the visitor arrived are kept. What is refused leaves no
 * trace, unlike a post: the visitor did not send anything.
 */
class KeepUnfinishedForm
{
    private const string EXTERNAL_ID_PREFIX = 'draft:';

    public function __construct(
        private readonly MapFormFields $mapFormFields,
        private readonly CheckCaptcha $checkCaptcha,
        private readonly PhoneNormalizer $phoneNormalizer,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  The posted fields as received
     */
    public function handle(LeadSource $source, array $input, ?string $origin, ?string $ip, ?string $userAgent): void
    {
        $options = FormOptions::of($source);
        $fields = FormFields::clean($input);
        $externalId = $this->externalId($fields);

        if ($externalId === null || ! $options->allowsOrigin($origin)) {
            return;
        }

        // The visitor took the tick away again, so what was kept goes.
        if (! filter_var($fields[FormOptions::CONSENT_FIELD] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->forget($source, $fields);

            return;
        }

        if (! $options->keepsUnfinished || array_key_exists($options->honeypot, $fields)) {
            return;
        }

        $payload = $this->ownFields($source, $this->checkCaptcha->withoutTokens($fields));

        if (! $this->canBeReached($this->mapFormFields->handle($source, $payload)->contact)) {
            return;
        }

        $submission = LeadSubmission::query()->firstOrNew(['source_id' => $source->id, 'external_id' => $externalId]);

        if ($submission->exists && $submission->status !== SubmissionStatus::Draft) {
            return;
        }

        try {
            $submission->fill([
                'status' => SubmissionStatus::Draft,
                'is_incomplete' => true,
                'payload' => $payload,
                'consent_text' => $options->consentText,
                'ip_address' => $ip,
                'user_agent' => $userAgent === null ? null : mb_substr(mb_scrub($userAgent), 0, 255),
                'received_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            // The same page said it twice at once; the other one is kept.
        }
    }

    /**
     * Deletes the draft of a visit: its form was sent after all, or the
     * visitor no longer agrees. One that became a lead already stays.
     *
     * @param  array<string, mixed>  $fields
     */
    public function forget(LeadSource $source, array $fields): void
    {
        $externalId = $this->externalId($fields);

        if ($externalId !== null) {
            LeadSubmission::query()
                ->where('source_id', $source->id)
                ->where('external_id', $externalId)
                ->where('status', SubmissionStatus::Draft)
                ->delete();
        }
    }

    /**
     * The visit, named by the random id the form made for it.
     *
     * @param  array<string, mixed>  $fields
     */
    private function externalId(array $fields): ?string
    {
        $id = $fields[FormOptions::DRAFT_FIELD] ?? null;

        return is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id) === 1 ? self::EXTERNAL_ID_PREFIX.$id : null;
    }

    /**
     * @param  array<string, string|int|float|bool|list<string|int|float|bool>>  $fields
     * @return array<string, string|int|float|bool|list<string|int|float|bool>>
     */
    private function ownFields(LeadSource $source, array $fields): array
    {
        $names = array_map(FormFields::comparableName(...), [
            ...array_map(strval(...), array_keys($source->field_map ?? [])),
            ...FieldTargets::AUTOMATIC_ATTRIBUTION,
            ...FieldTargets::CLICK_IDS,
        ]);

        $hasFinder = FormOptions::of($source)->hasFinder;

        return array_filter($fields, fn (string $name): bool => in_array(FormFields::comparableName($name), $names, true)
            || ($hasFinder && FormFinder::isOwnField($name)), ARRAY_FILTER_USE_KEY);
    }

    private function canBeReached(ContactData $contact): bool
    {
        return $contact->email !== null || $this->phoneNormalizer->toE164($contact->phone, $contact->countryCode) !== null;
    }
}
