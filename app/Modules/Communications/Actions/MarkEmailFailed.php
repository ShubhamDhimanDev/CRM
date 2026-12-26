<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Models\Email;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gives up on an email a user wrote: it is `failed`, and the timeline says
 * why. When it may have gone out all the same, it says so: sending it twice
 * would be worse.
 */
class MarkEmailFailed
{
    public function __construct(
        private readonly EmailTimeline $timeline,
        private readonly EmailFiles $files,
    ) {}

    public function handle(int $emailId, ?Throwable $exception): void
    {
        $email = DB::transaction(function () use ($emailId, $exception): ?Email {
            $email = Email::query()->lockForUpdate()->find($emailId);

            if ($email === null || $email->status !== EmailStatus::Queued) {
                return null;
            }

            $reason = match (true) {
                $email->attempted_at !== null => __('It is not known whether it was sent. Look in the Sent folder of your mailbox before you send it again.'),
                $exception instanceof MailboxFailed => $exception->getMessage(),
                default => __('The email could not be sent.'),
            };

            $email->update(['status' => EmailStatus::Failed, 'error' => Str::limit($reason, Email::ERROR_MAX - 3)]);
            $contact = $email->thread->contacts()->orderBy('contacts.id')->first();
            $this->timeline->recordFailure($email, $email->thread, $contact instanceof Contact ? $contact->id : null);

            return $email;
        });

        if ($email !== null) {
            $kept = $email->attachments ?? [];
            $email->update(['attachments' => null]);
            $this->files->delete($kept);
        }
    }
}
