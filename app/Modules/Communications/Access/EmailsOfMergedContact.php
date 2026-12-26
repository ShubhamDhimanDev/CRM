<?php

namespace App\Modules\Communications\Access;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Support\Facades\DB;

/**
 * Gives the email conversations of a merged contact to the survivor.
 */
class EmailsOfMergedContact implements ContactMergeParticipant
{
    private const string TABLE = 'email_thread_contact';

    public function label(): string
    {
        return __('Email conversations');
    }

    public function count(Contact $contact): int
    {
        return DB::table(self::TABLE)->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        $shared = DB::table(self::TABLE)->where('contact_id', $survivor->id)->pluck('email_thread_id')->all();

        foreach (array_chunk($shared, 500) as $threads) {
            DB::table(self::TABLE)->where('contact_id', $merged->id)->whereIn('email_thread_id', $threads)->delete();
        }

        DB::table(self::TABLE)->where('contact_id', $merged->id)->update(['contact_id' => $survivor->id]);
    }
}
