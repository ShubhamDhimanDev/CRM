<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Actions\RecordMarketingConsent;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\ConsentSource;
use App\Modules\Contacts\Actions\FindOrCreateContact;
use App\Modules\Contacts\Contracts\PhoneNormalizer;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactMatches;
use App\Modules\Leads\Data\CapturedLead;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Data\Settings\LeadCaptureSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Events\LeadCaptured;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Actions\CreateDeal;
use App\Modules\Pipelines\Actions\UpdateDeal;
use App\Modules\Pipelines\Data\DealData;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The one way a lead comes in (DES-0007 "Lead capture", K1, K8, K9): manual
 * entry, forms, ad platforms and imports all end here.
 *
 * In one transaction it finds or creates the contact, adds the lead to the
 * contact's open deal in the same pipeline when that deal is newer than
 * `leads.capture.dedupe_window_hours`, or creates a deal with its
 * attribution, and records it on the timeline. The assignment rules give a
 * new deal its owner. A deal the lead is added to only gains what it lacks,
 * so staff edits are never overwritten. A form or ad platform does not change
 * a contact that was there already: anybody can type somebody's phone number,
 * so the details the contact lacks are only shown with the enquiry. A submission that already has a
 * deal, by its row or by (source, external id), returns that deal unchanged.
 *
 * A form the visitor did not finish makes a deal marked as incomplete
 * (DES-0021 "Unfinished forms"); the mark goes when they send a form.
 *
 * A visitor who ticked the box for marketing emails or SMS gave their consent
 * for the address or number in the form (DES-0033, DES-0034).
 *
 * Captures run one at a time: two posts of the same form a moment apart
 * would otherwise both find no contact and create two. The submission may
 * be unsaved; it is then stored in the same transaction, so a refused
 * manual entry leaves no row. The caller authorises.
 */
class CaptureLead
{
    public const string CAPTURED = 'leads.captured';

    public const string RESUBMITTED = 'leads.resubmitted';

    /**
     * A form that was not finished, for a customer whose deal was there.
     */
    public const string UNFINISHED = 'leads.unfinished';

    private const string LOCK = 'leads:capture';

    private const int LOCK_SECONDS = 30;

    private const int LOCK_WAIT_SECONDS = 10;

    public function __construct(
        private readonly FindOrCreateContact $findOrCreateContact,
        private readonly ContactMatches $contactMatches,
        private readonly CreateDeal $createDeal,
        private readonly UpdateDeal $updateDeal,
        private readonly RecordAttribution $recordAttribution,
        private readonly AssignLead $assignLead,
        private readonly RecordLeadProducts $recordLeadProducts,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly RecordMarketingConsent $recordMarketingConsent,
        private readonly PhoneNormalizer $phones,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  User|null  $actor  The user entering the lead, who becomes the owner of a new deal unless the lead applies the assignment rules; null for captured leads, which always do
     *
     * @throws ValidationException when the contact or deal details are refused
     * @throws LogicException for a rejected submission
     */
    public function handle(LeadSubmission $submission, LeadData $lead, ?User $actor = null): CapturedLead
    {
        return Cache::lock(self::LOCK, self::LOCK_SECONDS)->block(
            self::LOCK_WAIT_SECONDS,
            fn (): CapturedLead => DB::transaction(fn (): CapturedLead => $this->capture($submission, $lead, $actor)),
        );
    }

    private function capture(LeadSubmission $submission, LeadData $lead, ?User $actor): CapturedLead
    {
        $submission = $this->stored($submission);

        if ($submission->deal !== null) {
            return new CapturedLead($submission->deal, $submission, isNewDeal: false);
        }

        if (in_array($submission->status, [SubmissionStatus::RejectedSpam, SubmissionStatus::RejectedInvalid], true)) {
            throw new LogicException("The lead submission [{$submission->id}] was rejected and cannot be captured.");
        }

        $source = $submission->source;
        $duplicate = $lead->contactId === null ? $this->possibleDuplicate($lead) : null;
        $owner = $lead->ownerId === null ? null : $this->owner($lead->ownerId);
        $contact = $this->contact($lead, $actor, $owner, fillsGaps: $source->isBuiltIn());
        $pipelineId = $this->pipelineId($lead, $source);

        $deal = $this->recentOpenDeal($contact, $pipelineId, $submission);
        $isNewDeal = $deal === null;

        $deal = $deal === null
            ? $this->createDeal->handle($actor, new DealData(
                contactId: $contact->id,
                title: $lead->title,
                pipelineId: $pipelineId,
                stageId: $lead->stageId,
                value: $lead->value,
                priority: $lead->priority,
            ), $owner, isImported: $source->type === SourceType::Import)
            : $this->fillValue($deal, $lead, $actor);

        if ($isNewDeal) {
            $this->recordAttribution->handle($deal, $source, $lead, $submission->received_at, $submission->is_incomplete);
        } elseif (! $submission->is_incomplete) {
            LeadAttribution::query()->where('deal_id', $deal->id)->where('is_incomplete', true)->update(['is_incomplete' => false]);
        }

        $skippedFields = $this->saveCustomFields($deal, $lead->customFields, $actor, $isNewDeal, isStrict: $source->isBuiltIn());

        $products = $this->recordLeadProducts->handle($deal, $lead);

        if (($tags = $this->tags($lead, $source)) !== []) {
            $deal->attachTags($tags, $actor);
        }

        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: match (true) {
                $isNewDeal => self::CAPTURED,
                $submission->is_incomplete => self::UNFINISHED,
                default => self::RESUBMITTED,
            },
            subject: $deal,
            summary: match (true) {
                $submission->is_incomplete => __('Form not finished: :source', ['source' => $source->name]),
                $isNewDeal => __('Lead captured: :source', ['source' => $source->name]),
                default => __('Another enquiry: :source', ['source' => $source->name]),
            },
            context: $deal,
            contactId: $contact->id,
            actor: $actor,
            body: $this->withProducts($source->isBuiltIn() ? $lead->message : $this->messageWithNewDetails($lead, $contact), $products),
            properties: array_filter([
                'submission_id' => $submission->id,
                'source_id' => $source->id,
                'source' => $source->name,
                'skipped_fields' => $skippedFields,
            ]),
        ));

        // A tick in a form that was not sent is no consent, and without an address there is nothing to agree to.
        if ($lead->marketingConsent !== null && ! $submission->is_incomplete && $lead->contact->email !== null) {
            $this->recordMarketingConsent->handle($contact, ConsentSource::Form, __(':source: :wording', ['source' => $source->name, 'wording' => $lead->marketingConsent]), $actor, $lead->contact->email);
        }

        $phone = $lead->smsConsent === null || $submission->is_incomplete ? null : $this->phones->toE164($lead->contact->phone, $lead->contact->countryCode);

        if ($phone !== null) {
            $this->recordMarketingConsent->handle($contact, ConsentSource::Form, __(':source: :wording', ['source' => $source->name, 'wording' => $lead->smsConsent]), $actor, $phone, ChannelType::Sms);
        }

        if ($isNewDeal && $owner === null && ($actor === null || $lead->appliesAssignmentRules)) {
            $deal = $this->assignLead->handle($deal);
        }

        if ($duplicate !== null && $duplicate->id !== $contact->id) {
            $this->recordPossibleDuplicate($deal, $contact, $duplicate);
        }

        $submission->fill([
            'status' => $isNewDeal ? SubmissionStatus::Created : SubmissionStatus::Attached,
            'deal_id' => $deal->id,
            'rejection' => null,
            'processed_at' => now(),
        ])->save();

        DB::afterCommit(fn () => LeadCaptured::dispatch($deal->id, $submission->id, $isNewDeal, isImported: $source->type === SourceType::Import));

        return new CapturedLead($deal, $submission, $isNewDeal);
    }

    /**
     * The submission's row, locked: its own, the one with the same source and
     * external id, or a new one.
     */
    private function stored(LeadSubmission $submission): LeadSubmission
    {
        if ($submission->exists) {
            return LeadSubmission::query()->lockForUpdate()->findOrFail($submission->id);
        }

        $existing = $submission->external_id === null ? null : LeadSubmission::query()
            ->where('source_id', $submission->source_id)
            ->where('external_id', $submission->external_id)
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $submission->save();

        return $submission;
    }

    /**
     * The contact the phone number belongs to when the email belongs to
     * another one. The email match wins (#16).
     */
    private function possibleDuplicate(LeadData $lead): ?Contact
    {
        $details = $lead->contact->attributes();

        return $this->contactMatches->byEmail($details['email']) === null
            ? null
            : $this->contactMatches->byPhone($details['phone'], $details['country_code']);
    }

    /**
     * @throws ValidationException keyed `contact_id`, or by contact column
     */
    private function contact(LeadData $lead, ?User $actor, ?User $owner, bool $fillsGaps): Contact
    {
        if ($lead->contactId === null) {
            return $this->findOrCreateContact->handle($actor, $lead->contact, $owner, fillsGaps: $fillsGaps);
        }

        return Contact::query()->find($lead->contactId)
            ?? throw ValidationException::withMessages(['contact_id' => __('Choose a contact.')]);
    }

    /**
     * @param  list<string>  $products
     */
    private function withProducts(?string $message, array $products): ?string
    {
        return $products === []
            ? $message
            : implode("\n\n", array_filter([$message, __('Products:').' '.implode(', ', $products)]));
    }

    /**
     * The message, after the details the contact that was there already lacks,
     * so that staff can check them and add them by hand.
     */
    private function messageWithNewDetails(LeadData $lead, Contact $contact): ?string
    {
        if ($contact->wasRecentlyCreated) {
            return $lead->message;
        }

        $labels = [
            'first_name' => __('First name'),
            'last_name' => __('Last name'),
            'email' => __('Email'),
            'phone' => __('Phone'),
            'address_line1' => __('Address line 1'),
            'address_line2' => __('Address line 2'),
            'locality' => __('Suburb or city'),
            'region' => __('State or region'),
            'postcode' => __('Postcode'),
        ];
        $details = [];

        foreach (array_intersect_key($lead->contact->attributes(), $labels) as $column => $value) {
            if ($value !== null && $value !== '' && in_array($contact->getAttribute($column), [null, ''], true)) {
                $details[] = "{$labels[$column]}: {$value}";
            }
        }

        if ($details === []) {
            return $lead->message;
        }

        return implode("\n\n", array_filter([
            __('Not on the contact yet, please check:')."\n".implode("\n", $details),
            $lead->message,
        ]));
    }

    /**
     * @throws ValidationException keyed `owner_id`
     */
    private function owner(int $ownerId): User
    {
        return User::query()->whereNull('deactivated_at')->find($ownerId)
            ?? throw ValidationException::withMessages(['owner_id' => __('Choose an active user.')]);
    }

    /**
     * The lead's pipeline, else the source's while it is active, else the
     * default pipeline. Null when there is none; `CreateDeal` explains that.
     */
    private function pipelineId(LeadData $lead, LeadSource $source): ?int
    {
        if ($lead->pipelineId !== null) {
            return $lead->pipelineId;
        }

        if ($source->pipeline !== null && ! $source->pipeline->isArchived()) {
            return $source->pipeline->id;
        }

        return Pipeline::query()->where('is_default', true)->first()?->id;
    }

    private function recentOpenDeal(Contact $contact, ?int $pipelineId, LeadSubmission $submission): ?Deal
    {
        $hours = $this->settings->get(LeadCaptureSettings::class)->dedupe_window_hours;

        if ($hours === 0 || $pipelineId === null || $contact->wasRecentlyCreated) {
            return null;
        }

        return Deal::query()
            ->where('contact_id', $contact->id)
            ->where('pipeline_id', $pipelineId)
            ->where('status', DealStatus::Open)
            ->where('created_at', '>=', $submission->received_at->subHours($hours))
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
    }

    private function fillValue(Deal $deal, LeadData $lead, ?User $actor): Deal
    {
        return $deal->value !== null || $lead->value === null
            ? $deal
            : $this->updateDeal->handle($actor, $deal, $deal->title, $lead->value, $deal->priority);
    }

    /**
     * Saves the lead's custom field values. Manual entry and imports are
     * strict: a wrong or missing value is refused, so the user corrects it.
     * Any other lead
     * is worth more than one bad answer, so the values that do not fit are
     * left out and their keys returned.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>
     *
     * @throws ValidationException keyed `custom_fields.<key>`
     */
    private function saveCustomFields(Deal $deal, array $values, ?User $actor, bool $isNewDeal, bool $isStrict): array
    {
        if (! $isNewDeal) {
            $blank = array_filter($deal->customFields(), fn (mixed $value): bool => $value === null || $value === '' || $value === []);
            $values = array_intersect_key($values, $blank);
        }

        if ($isStrict) {
            $deal->saveCustomFields($values, $actor, requiresAll: $isNewDeal);

            return [];
        }

        if ($values === []) {
            return [];
        }

        try {
            $deal->saveCustomFields($values, $actor, requiresAll: false);

            return [];
        } catch (ValidationException $exception) {
            $refused = [];

            foreach (array_keys($exception->errors()) as $errorKey) {
                $refused[] = explode('.', $errorKey)[1] ?? $errorKey;
            }

            $refused = array_values(array_unique($refused));
            $deal->saveCustomFields(array_diff_key($values, array_flip($refused)), $actor, requiresAll: false);

            return $refused;
        }
    }

    /**
     * The lead's tags and the source's default tags.
     *
     * @return list<string>
     */
    private function tags(LeadData $lead, LeadSource $source): array
    {
        $defaults = $source->options['default_tags'] ?? [];

        return array_values(array_unique([...$lead->tags, ...array_filter(is_array($defaults) ? $defaults : [], is_string(...))]));
    }

    /**
     * Notes once per pair that two contacts may be the same person. It does
     * not name the other contact, whom the reader may not be allowed to see.
     */
    private function recordPossibleDuplicate(Deal $deal, Contact $contact, Contact $duplicate): void
    {
        $isRecorded = Activity::query()
            ->where('contact_id', $contact->id)
            ->where('type', TimelineEntryType::CONTACT_POSSIBLE_DUPLICATE)
            ->where('properties->duplicate_contact_id', $duplicate->id)
            ->exists();

        if ($isRecorded) {
            return;
        }

        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: TimelineEntryType::CONTACT_POSSIBLE_DUPLICATE,
            subject: $contact,
            summary: __('Possible duplicate: the phone number belongs to another contact'),
            context: $deal,
            contactId: $contact->id,
            properties: ['duplicate_contact_id' => $duplicate->id],
        ));
    }
}
