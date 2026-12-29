<?php

namespace App\Modules\Automation\Listeners;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Contracts\IgnoresEvents;
use App\Modules\Automation\Jobs\EvaluateTrigger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldBeDiscovered;
use Illuminate\Support\Str;

/**
 * The one generic listener on every registered trigger event (DES-0008
 * "Automation registry"): it queues the trigger's evaluation on the
 * `automation` queue and does no other work in the producer's process.
 *
 * Each occurrence gets an id here, so a retried evaluation job plans
 * nothing new (N4). Registered by `AutomationRegistry::addTrigger()`, never
 * by event discovery.
 */
final class QueueTriggerEvaluation implements ShouldBeDiscovered
{
    public function __construct(private readonly AutomationRegistry $registry) {}

    public static function shouldBeDiscovered(): bool
    {
        return false;
    }

    /**
     * @param  class-string  $listenedTo  The class or interface of the event this call is for
     */
    public function handle(object $event, string $listenedTo): void
    {
        foreach ($this->registry->triggersOf($listenedTo) as $trigger) {
            if ($trigger instanceof IgnoresEvents && $trigger->ignores($event)) {
                continue;
            }

            EvaluateTrigger::dispatch($trigger->key(), $event, (string) Str::uuid(), CarbonImmutable::now('UTC'));
        }
    }
}
