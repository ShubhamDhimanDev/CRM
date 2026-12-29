<?php

namespace App\Modules\Leads\Data;

/**
 * An email sequence as an admin enters it (DES-0025).
 */
final readonly class EmailSequenceData
{
    /**
     * @param  list<array{id: int|null, wait_value: int, wait_unit: string, send_at: string|null, subject: string, body: string}>  $emails  `id` keeps an email that exists; the order does not count, the waiting times do
     */
    public function __construct(
        public string $name,
        public int $stageId,
        public bool $stopsOnReply,
        public array $emails,
    ) {}
}
