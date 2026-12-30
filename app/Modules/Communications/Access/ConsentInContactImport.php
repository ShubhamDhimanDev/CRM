<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\Actions\RecordMarketingConsent;
use App\Modules\Communications\Data\ConsentAnswer;
use App\Modules\Communications\Enums\ConsentSource;
use App\Modules\Contacts\Contracts\ContactImportExtension;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportRow;

/**
 * Takes consents to marketing emails over from a file (DES-0033), for example
 * from the newsletter service a client used before. Only a clear yes counts.
 */
class ConsentInContactImport implements ContactImportExtension
{
    private const string FIELD = 'communications.marketing_consent';

    public function __construct(private readonly RecordMarketingConsent $recordConsent) {}

    public function fields(): array
    {
        return [
            new ImportField(self::FIELD, __('Agreed to marketing emails (yes or no)'), __('Contact'), ['marketing consent', 'email marketing consent', 'marketing opt in', 'accepts marketing', 'accepts email marketing']),
        ];
    }

    public function import(Contact $contact, ImportRow $row): bool
    {
        $address = $row->text('contact.email');

        return $address !== null
            && ConsentAnswer::isYes($row->text(self::FIELD))
            && $this->recordConsent->handle($contact, ConsentSource::Import, __('"Yes" in an imported file'), $row->user, $address);
    }
}
