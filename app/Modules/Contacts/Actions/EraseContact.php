<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Events\ContactErased;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\DeleteDocuments;
use App\Modules\Platform\Actions\EraseRecordExtras;
use App\Modules\Platform\Actions\EraseRecordTraces;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Actions\ScrubAuditEntries;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\RecordIds;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Erases the personal data of a contact for good (DES-0013). There is no undo.
 *
 * In one transaction every `ContactErasureParticipant` erases its records, the
 * modules erase what they keep about those (planned steps, alerts, timeline
 * entries), names and values leave the audit log, and the contact and those
 * merged into it become an empty row. Accepted quotes, issued invoices and
 * payments stay. Files are deleted after commit.
 *
 * Audited as `contacts.contact.erased` with numbers only; `ContactErased` is
 * dispatched after commit. The caller authorises `erase` on the contact.
 */
class EraseContact
{
    public const string AUDIT_EVENT = Contact::ALIAS.'.erased';

    public function __construct(
        private readonly ContactErasureParticipants $participants,
        private readonly EraseRecordTraces $eraseTraces,
        private readonly EraseRecordExtras $eraseExtras,
        private readonly ScrubAuditEntries $scrubAuditEntries,
        private readonly RecordAudit $recordAudit,
        private readonly DeleteDocuments $deleteDocuments,
    ) {}

    /**
     * @param  User|null  $actor  Null for the daily job
     *
     * @throws ValidationException keyed `contact` when it was erased already or something is still open
     */
    public function handle(?User $actor, Contact $contact): Contact
    {
        return DB::transaction(function () use ($actor, $contact): Contact {
            $contact = Contact::withTrashed()->lockForUpdate()->findOrFail($contact->id);

            if ($contact->erased_at !== null) {
                throw ValidationException::withMessages(['contact' => __('The personal data of this contact was erased already.')]);
            }

            $this->refuseWhileOpen($contact);

            $mergedIds = $this->idsMergedInto($contact);
            $counts = [];
            $erased = (new RecordIds)->add(Contact::ALIAS, [$contact->id, ...$mergedIds]);
            $kept = new RecordIds;
            $files = [];
            $keptAttributes = [];

            foreach ($this->participants->all() as $participant) {
                $counts[$participant->label()] = $participant->count($contact);
                $result = $participant->erase($contact);
                $erased->merge($result->erased);
                $kept->merge($result->kept);
                array_push($files, ...$result->files);
                array_push($keptAttributes, ...$result->keptAttributes);
            }

            $erased->merge($this->eraseTraces->handle((new RecordIds)->merge($erased)->merge($kept)));
            $this->eraseExtras->handle(Contact::ALIAS, $erased->of(Contact::ALIAS), withTags: true);

            foreach ($erased->of(Contact::ALIAS) as $id) {
                $this->emptyRow($id);
            }

            $this->scrubAuditEntries->erased($erased->without($kept));
            $this->scrubAuditEntries->kept($kept, array_values(array_unique($keptAttributes)));

            $contact->refresh();
            $this->recordAudit->handle(new AuditEntry(
                event: self::AUDIT_EVENT,
                subject: $contact,
                context: array_filter([
                    'erased' => array_filter($counts),
                    'merged_contacts' => count($mergedIds),
                    'automatic' => $actor === null,
                ]),
                actorId: $actor?->id,
            ));

            $this->deleteDocuments->handle($files);
            DB::afterCommit(fn () => ContactErased::dispatch($contact->id));

            return $contact;
        }, attempts: 3);
    }

    /**
     * @throws ValidationException keyed `contact`
     */
    private function refuseWhileOpen(Contact $contact): void
    {
        $refusals = [];

        foreach ($this->participants->all() as $participant) {
            foreach ($participant->refusals($contact) as $refusal) {
                $refusals[] = $refusal->label;
            }
        }

        if ($refusals !== []) {
            throw ValidationException::withMessages(['contact' => array_values(array_unique($refusals))]);
        }
    }

    /**
     * @return list<int>
     */
    private function idsMergedInto(Contact $contact): array
    {
        return array_values(Contact::withTrashed()
            ->where('merged_into_id', $contact->id)
            ->get(['id'])
            ->map(fn (Contact $merged): int => $merged->id)
            ->all());
    }

    /**
     * Owner and team stay, so that the same people reach what is left.
     */
    private function emptyRow(int $id): void
    {
        Contact::withTrashed()->whereKey($id)->toBase()->update([
            'first_name' => __('Erased contact'),
            'display_name' => __('Erased contact :id', ['id' => $id]),
            ...array_fill_keys(['last_name', 'email', 'email_normalized', 'phone', 'phone_e164', 'address_line1', 'address_line2', 'locality', 'region', 'postcode', 'country_code', 'company_id'], null),
            'erased_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
