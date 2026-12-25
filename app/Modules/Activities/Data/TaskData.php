<?php

namespace App\Modules\Activities\Data;

use Carbon\CarbonImmutable;

/**
 * What a task says (DES-0007 "Activities"), from a form or an automation
 * step; `Actions\TaskRules` checks it.
 */
final readonly class TaskData
{
    /**
     * @param  string  $type  A key of the `activities.task_types` setting
     * @param  int|null  $ownerId  Who has to do it
     * @param  CarbonImmutable|null  $dueAt  With `$dueHasTime` false only its day counts, in the install timezone
     * @param  string|null  $contextType  The linked record's morph alias, such as `pipelines.deal`; with `$contextId`
     */
    public function __construct(
        public string $title,
        public string $type,
        public ?int $ownerId,
        public ?string $description = null,
        public ?CarbonImmutable $dueAt = null,
        public bool $dueHasTime = false,
        public ?string $contextType = null,
        public ?int $contextId = null,
    ) {}
}
