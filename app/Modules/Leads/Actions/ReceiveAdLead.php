<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Contracts\AdLeadSource;
use App\Modules\Leads\Contracts\AdPlatformFailed;
use App\Modules\Leads\Data\AdForm;
use App\Modules\Leads\Data\AdFormQuestion;
use App\Modules\Leads\Data\AdLead;
use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Jobs\ProcessLeadSubmission;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use Carbon\CarbonImmutable;

/**
 * Takes in one lead of an ad platform (DES-0007 "Lead capture", K8, #8, #9):
 * stores it under the source of its form and queues it like a form post.
 * The platform's lead id makes a repeated delivery the same submission.
 *
 * A form the CRM has not seen becomes a source, switched off. While a source
 * is off its leads are stored as refused, with their answers, so they can be
 * taken in later (`RetryLeadSubmission`).
 */
class ReceiveAdLead
{
    public function __construct(private readonly RegisterAdForm $registerAdForm) {}

    public function handle(AdLeadSource $platform, AdLead $lead, CarbonImmutable $receivedAt): LeadSubmission
    {
        $source = $this->source($platform, $lead);
        $formName = $source->options[RegisterAdForm::OPTION]['name'] ?? null;
        $rejection = $source->acceptsSubmissions() ? null : RejectionReason::SourceInactive;

        $submission = LeadSubmission::query()->createOrFirst([
            'source_id' => $source->id,
            'external_id' => $lead->id,
        ], [
            'status' => $rejection?->status() ?? SubmissionStatus::Pending,
            'payload' => $lead->toPayload(is_string($formName) ? $formName : null),
            'rejection' => $rejection?->value,
            'received_at' => $receivedAt,
            'processed_at' => $rejection === null ? null : now(),
        ]);

        if ($submission->status === SubmissionStatus::Pending) {
            ProcessLeadSubmission::dispatch($submission->id);
        }

        return $submission;
    }

    /**
     * The source of the lead's form. When the lead itself describes the form,
     * a question that is new is added to it.
     */
    public function source(AdLeadSource $platform, AdLead $lead): LeadSource
    {
        if ($lead->questions !== []) {
            return $this->registerAdForm->handle($platform, new AdForm($lead->formId, null, questions: $lead->questions));
        }

        return LeadSource::query()->where('key', RegisterAdForm::keyFor($platform->key(), $lead->formId))->first()
            ?? $this->registerAdForm->handle($platform, $this->form($platform, $lead));
    }

    /**
     * The form as the platform describes it, else as the lead shows it: a
     * lead is not held up by a form that cannot be read.
     */
    private function form(AdLeadSource $platform, AdLead $lead): AdForm
    {
        try {
            $form = $platform->findForm($lead->formId);
        } catch (AdPlatformFailed) {
            $form = null;
        }

        return $form ?? new AdForm($lead->formId, null, questions: array_map(
            fn (int|string $name): AdFormQuestion => new AdFormQuestion((string) $name),
            array_keys($lead->answers),
        ));
    }
}
