<?php

namespace App\Modules\Contacts\Queries;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;

/**
 * What erasing a contact would do (DES-0013): what has to be finished first,
 * what is erased and which documents stay. `EraseContact` asks again.
 */
class ErasurePreview
{
    public function __construct(private readonly ContactErasureParticipants $participants) {}

    /**
     * @return array{refusals: list<array{label: string, name: string|null, url: string|null}>, erased: list<array{label: string, count: int}>, kept: list<array{label: string, name: string|null, url: string|null}>}
     */
    public function handle(Contact $contact, User $user): array
    {
        $refusals = [];
        $erased = [];

        foreach ($this->participants->all() as $participant) {
            array_push($refusals, ...$participant->refusals($contact));
            $count = $participant->count($contact);

            if ($count > 0) {
                $erased[] = ['label' => $participant->label(), 'count' => $count];
            }
        }

        return [
            'refusals' => array_map(fn (RecordLink $link): array => $link->toArray($user), $refusals),
            'erased' => $erased,
            'kept' => $this->kept($contact, $user),
        ];
    }

    /**
     * The documents that stay, also after erasing.
     *
     * @return list<array{label: string, name: string|null, url: string|null}>
     */
    public function kept(Contact $contact, User $user): array
    {
        $kept = [];

        foreach ($this->participants->all() as $participant) {
            array_push($kept, ...$participant->kept($contact));
        }

        return array_map(fn (RecordLink $link): array => $link->toArray($user), $kept);
    }
}
