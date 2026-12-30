<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\Actions\RecordMarketingConsent;
use App\Modules\Communications\Data\ConsentAnswer;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\ConsentSource;
use App\Modules\Contacts\Contracts\ContactImportExtension;
use App\Modules\Contacts\Contracts\PhoneNormalizer;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportRow;

/**
 * Takes consents to marketing emails and SMS over from a file (DES-0033), for example
 * from the newsletter service a client used before. Only a clear yes counts.
 */
class ConsentInContactImport implements ContactImportExtension
{
    private const string FIELD = 'communications.marketing_consent';

    private const string SMS_FIELD = 'communications.sms_consent';

    public function __construct(
        private readonly RecordMarketingConsent $recordConsent,
        private readonly PhoneNormalizer $phones,
    ) {}

    public function fields(): array
    {
        return [
            new ImportField(self::FIELD, __('Agreed to marketing emails (yes or no)'), __('Contact'), ['marketing consent', 'email marketing consent', 'marketing opt in', 'accepts marketing', 'accepts email marketing']),
            new ImportField(self::SMS_FIELD, __('Agreed to marketing SMS (yes or no)'), __('Contact'), ['sms consent', 'sms marketing consent', 'sms opt in', 'accepts sms marketing']),
        ];
    }

    public function import(Contact $contact, ImportRow $row): bool
    {
        $email = $this->record($contact, $row, self::FIELD, $row->text('contact.email'), ChannelType::Email);
        $sms = $this->record($contact, $row, self::SMS_FIELD, $this->phones->toE164($row->text('contact.phone')), ChannelType::Sms);

        return $email || $sms;
    }

    /**
     * For the address or number of the row, which need not be the one the
     * contact has.
     */
    private function record(Contact $contact, ImportRow $row, string $field, ?string $address, ChannelType $channel): bool
    {
        return $address !== null
            && ConsentAnswer::isYes($row->text($field))
            && $this->recordConsent->handle($contact, ConsentSource::Import, __('"Yes" in an imported file'), $row->user, $address, $channel);
    }
}
