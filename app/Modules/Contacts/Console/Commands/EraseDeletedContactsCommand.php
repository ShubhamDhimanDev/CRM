<?php

namespace App\Modules\Contacts\Console\Commands;

use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Erases contacts that were deleted, or merged into another, 30 days ago
 * (DES-0013 E8), each in its own transaction. Scheduled daily. One with
 * something still open stays and is tried again the next day.
 */
#[Signature('contacts:erase-deleted')]
#[Description('Erase the personal data of contacts deleted or merged more than 30 days ago')]
class EraseDeletedContactsCommand extends Command
{
    public const int DAYS = 30;

    /**
     * Contacts looked at in one run.
     */
    private const int LIMIT = 200;

    public function handle(EraseContact $eraseContact): int
    {
        $erased = 0;
        $open = 0;

        $contacts = Contact::onlyTrashed()
            ->whereNull('erased_at')
            ->where('deleted_at', '<=', now()->subDays(self::DAYS))
            ->orderByDesc('deleted_at')
            ->limit(self::LIMIT)
            ->get();

        foreach ($contacts as $contact) {
            try {
                $eraseContact->handle(null, $contact);
                $erased++;
            } catch (ValidationException) {
                $open++;
            }
        }

        $this->components->info("Contacts erased: {$erased}. Still open: {$open}.");

        return self::SUCCESS;
    }
}
