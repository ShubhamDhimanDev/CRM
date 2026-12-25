<?php

namespace App\Modules\Automation\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something that happened which rules can react to (DES-0008 "Automation
 * registry"), registered by the module that owns the event in
 * `AutomationRegistry`.
 *
 * Automation listens to `event()` generically, so it never imports the
 * producer's classes (DES-0001). The event carries ids only; `subject()` is
 * called in the queue worker.
 */
interface Trigger
{
    /**
     * The trigger key, `<module-key>.<snake_case>`, for example `quotes.quote_sent`.
     */
    public function key(): string;

    /**
     * What happened, for administrators, for example `An invoice is issued`.
     */
    public function label(): string;

    /**
     * The key of the module that owns the trigger; the trigger is skipped while it is disabled.
     */
    public function module(): string;

    /**
     * The event class that fires the trigger.
     *
     * @return class-string
     */
    public function event(): string;

    /**
     * The record the event is about, which the rule's conditions and actions
     * receive; null when it no longer exists (nothing runs then). The model
     * needs a morph alias.
     */
    public function subject(object $event): ?Model;

    /**
     * The times a timed step may be relative to besides the trigger time,
     * for example `booking.starts_at` or `invoice.due_on`.
     *
     * @return list<string>
     */
    public function anchors(): array;

    /**
     * The name of a declared anchor as it follows "3 days after", for example
     * `the due date`.
     */
    public function anchorLabel(string $anchor): string;

    /**
     * The time of a declared anchor for the subject; null when the subject
     * has none (the step is then skipped). A date-only anchor means 00:00
     * local of that date: return `$clock->startOfLocalDay($date)` with the
     * `Automation\Contracts\Clock` from the container. When an anchor time
     * changes (a rescheduled booking), the owning module calls
     * `Actions\ReplanScheduledActions`.
     */
    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable;
}
