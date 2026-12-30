<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Contacts\Data\ContactData;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use Carbon\CarbonImmutable;

/**
 * Makes a lead of a missed call or an SMS to the business number (DES-0034,
 * #13). Doing it twice for the same one changes nothing. While the source is
 * switched off, or missing before `crm:upgrade` added it, there is no lead.
 */
class CapturePhoneLead
{
    public function __construct(private readonly CaptureLead $captureLead) {}

    /**
     * @param  string  $externalId  Names the call or SMS
     * @param  string  $phone  In E.164 form
     * @param  int|null  $contactId  When it is a customer the CRM knows
     */
    public function handle(string $externalId, string $phone, string $title, CarbonImmutable $receivedAt, ?string $message = null, ?int $contactId = null): void
    {
        $source = LeadSource::query()->where('key', LeadSource::PHONE)->first();

        if ($source === null || ! $source->acceptsSubmissions()) {
            return;
        }

        $this->captureLead->handle(new LeadSubmission([
            'source_id' => $source->id,
            'external_id' => $externalId,
            'status' => SubmissionStatus::Pending,
            'payload' => array_filter(['phone' => $phone, 'message' => $message]),
            'received_at' => $receivedAt,
        ]), new LeadData(
            contact: new ContactData(phone: $phone),
            contactId: $contactId,
            title: $title,
            message: $message,
        ));
    }
}
