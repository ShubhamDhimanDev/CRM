<?php

namespace App\Modules\Activities\Data;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of record that has a timeline and takes notes and call logs, such
 * as a deal or a contact (K7). Viewing the record (its policy's `view`)
 * allows viewing its timeline and adding entries to it. Tasks can be linked
 * to it too.
 */
final readonly class TimelineTarget
{
    /**
     * @param  string  $alias  The record's morph alias, such as `pipelines.deal`
     * @param  Closure(Model): ?int  $contactId  The contact of a record, so its entries also show on the contact's timeline
     * @param  bool  $listsByContact  Whether its timeline is every entry of the contact (contacts) rather than the entries whose context is the record (deals)
     * @param  Closure(Model): ?int|null  $teamId  The team of a record whose tasks belong to that team (deals)
     * @param  Closure(Model): ?int|null  $ownerId  The user who has the record, who gets the tasks automation creates for it (deals)
     * @param  Closure(Model): string|null  $title  What a link to the record says
     * @param  Closure(Model): string|null  $url  The record's page
     * @param  Closure(list<int>): iterable<Model>|null  $openOf  The records of these contacts that are still worked on (open deals)
     */
    public function __construct(
        public string $alias,
        public Closure $contactId,
        public bool $listsByContact = false,
        public ?Closure $teamId = null,
        public ?Closure $title = null,
        public ?Closure $url = null,
        public ?Closure $ownerId = null,
        public ?Closure $openOf = null,
    ) {}

    public function contactIdOf(Model $record): ?int
    {
        return ($this->contactId)($record);
    }

    public function teamIdOf(Model $record): ?int
    {
        return $this->teamId === null ? null : ($this->teamId)($record);
    }

    public function ownerIdOf(Model $record): ?int
    {
        return $this->ownerId === null ? null : ($this->ownerId)($record);
    }

    public function titleOf(Model $record): ?string
    {
        return $this->title === null ? null : ($this->title)($record);
    }

    public function urlOf(Model $record): ?string
    {
        return $this->url === null ? null : ($this->url)($record);
    }
}
