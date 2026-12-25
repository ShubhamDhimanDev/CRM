<?php

namespace App\Modules\Activities\Data;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry to record on the timelines (DES-0007 "Timeline and tasks").
 *
 * `subject` is what the entry is about, `context` the worked record whose
 * timeline shows it (usually the deal) and `contactId` the contact whose
 * timeline also shows it (K7).
 */
final readonly class TimelineEntry
{
    /**
     * @param  array<string, mixed>  $properties  Type data, such as a call's direction and outcome
     * @param  bool|null  $countsAsContact  Whether it is a contact with the customer; null for what its type says
     */
    public function __construct(
        public string $type,
        public Model $subject,
        public string $summary,
        public ?Model $context = null,
        public ?int $contactId = null,
        public ?User $actor = null,
        public ?string $body = null,
        public array $properties = [],
        public ?CarbonImmutable $occurredAt = null,
        public ?bool $countsAsContact = null,
    ) {}
}
