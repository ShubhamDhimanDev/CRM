<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\DeleteDocuments;
use App\Modules\Platform\Contracts\RecordTraceEraser;
use App\Modules\Platform\Data\RecordIds;
use Illuminate\Support\Facades\DB;

/**
 * Deletes the email conversations of an erased contact as a whole, private
 * ones and those with a second contact included, and any other conversation
 * filed under one of their records (DES-0013). The emails in the mailbox
 * itself are not touched.
 */
class EmailsOfErasedContact implements ContactErasureParticipant, RecordTraceEraser
{
    private const string CONTACTS = 'email_thread_contact';

    public function __construct(private readonly DeleteDocuments $deleteDocuments) {}

    public function label(): string
    {
        return __('Email conversations');
    }

    public function count(Contact $contact): int
    {
        return count($this->threadsOf($contact));
    }

    public function refusals(Contact $contact): array
    {
        $isSending = Email::query()
            ->whereIn('email_thread_id', DB::table(self::CONTACTS)->select('email_thread_id')->where('contact_id', $contact->id))
            ->where('status', EmailStatus::Queued)
            ->exists();

        return $isSending ? [new RecordLink(__('An email to this contact is being sent. Try again in a few minutes.'))] : [];
    }

    public function kept(Contact $contact): array
    {
        return [];
    }

    public function erase(Contact $contact): ErasedRecords
    {
        return new ErasedRecords(erased: $this->delete($this->threadsOf($contact)));
    }

    public function eraseTraces(RecordIds $records): RecordIds
    {
        $deleted = new RecordIds;

        foreach ($records->chunks() as [$alias, $ids]) {
            $threads = EmailThread::query()->where('context_type', $alias)->whereIn('context_id', $ids)->get(['id']);
            $deleted->merge($this->delete(array_values($threads->map(fn (EmailThread $thread): int => $thread->id)->all())));
        }

        return $deleted;
    }

    /**
     * @return list<int>
     */
    private function threadsOf(Contact $contact): array
    {
        return array_values(EmailThread::query()
            ->whereIn('id', DB::table(self::CONTACTS)->select('email_thread_id')->where('contact_id', $contact->id))
            ->get(['id'])
            ->map(fn (EmailThread $thread): int => $thread->id)
            ->all());
    }

    /**
     * @param  list<int>  $threadIds
     */
    private function delete(array $threadIds): RecordIds
    {
        $deleted = new RecordIds;
        $files = [];

        foreach (array_chunk($threadIds, RecordIds::CHUNK) as $chunk) {
            foreach (Email::query()->whereIn('email_thread_id', $chunk)->get(['id', 'attachments']) as $email) {
                $deleted->add(Email::ALIAS, [$email->id]);

                foreach ($email->attachments ?? [] as $file) {
                    if (isset($file['path'])) {
                        $files[] = $file['path'];
                    }
                }
            }

            Email::query()->whereIn('email_thread_id', $chunk)->toBase()->delete();
            DB::table(self::CONTACTS)->whereIn('email_thread_id', $chunk)->delete();
            EmailThread::query()->whereKey($chunk)->toBase()->delete();
            $deleted->add(EmailThread::ALIAS, $chunk);
        }

        $this->deleteDocuments->handle($files);

        return $deleted;
    }
}
