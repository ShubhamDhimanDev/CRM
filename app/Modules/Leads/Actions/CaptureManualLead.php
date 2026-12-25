<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Data\CapturedLead;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Data\Settings\LeadCaptureSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Validation\ValidationException;

/**
 * A lead entered by hand (DES-0007 "Lead capture", #14): `CaptureLead` with
 * the `manual` source, the creator becoming the owner unless the
 * lead applies the assignment rules. The caller authorises
 * `pipelines.deal.create` and the chosen contact.
 */
class CaptureManualLead
{
    public function __construct(
        private readonly CaptureLead $captureLead,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  The form as entered, kept on the submission
     *
     * @throws ValidationException
     */
    public function handle(User $actor, LeadData $lead, array $payload): CapturedLead
    {
        $submission = new LeadSubmission([
            'source_id' => $this->source()->id,
            'status' => SubmissionStatus::Pending,
            'payload' => $payload,
            'received_at' => now(),
        ]);

        return $this->captureLead->handle($submission, $lead, $actor);
    }

    /**
     * @throws ValidationException keyed `source`
     */
    private function source(): LeadSource
    {
        $sourceId = $this->settings->get(LeadCaptureSettings::class)->manual_source_id;
        $manual = LeadSource::query()->where('type', SourceType::Manual);

        return ($sourceId === null ? null : (clone $manual)->find($sourceId))
            ?? $manual->where('key', LeadSource::MANUAL)->first()
            ?? throw ValidationException::withMessages(['source' => __('The manual lead source is missing. Run `php artisan crm:upgrade` to add it.')]);
    }
}
