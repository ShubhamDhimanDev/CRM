<?php

namespace App\Modules\Automation\Data;

use App\Modules\Platform\Enums\ActorType;
use Carbon\CarbonImmutable;

/**
 * What an action's `handle()` receives besides the subject and its
 * parameters (DES-0008 "Automation registry").
 *
 * Automation runs as the system actor; effects that the called Actions
 * audit carry the rule key as the actor label.
 */
final readonly class ActionContext
{
    /**
     * @param  string  $idempotencyKey  Unique per step and trigger occurrence; pass it (or a key derived from it) to the effect (N4)
     * @param  string  $ruleKey  The rule the step belongs to, for example `quotes.follow_up_tasks`
     * @param  string  $stepKey  The step within the rule, for example `day_1`
     * @param  string  $triggerKey  The trigger that fired, for example `quotes.quote_sent`
     * @param  CarbonImmutable  $occurredAt  When the trigger fired (UTC)
     * @param  int  $attempt  1 for the first try, higher on retries
     */
    public function __construct(
        public string $idempotencyKey,
        public string $ruleKey,
        public string $stepKey,
        public string $triggerKey,
        public CarbonImmutable $occurredAt,
        public int $attempt = 1,
    ) {}

    /**
     * The actor of every automated effect.
     */
    public function actorType(): ActorType
    {
        return ActorType::System;
    }

    /**
     * The actor label for audit entries of automated effects: the rule key.
     */
    public function actorLabel(): string
    {
        return $this->ruleKey;
    }
}
