<?php

namespace Tests\Feature\Modules\Automation\Fixtures;

use App\Models\User;
use App\Modules\Automation\Contracts\Trigger;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A test trigger: fired by `EntryPosted`, about the user the event names,
 * with optional declared anchors whose times come from closures.
 */
final class TestTrigger implements Trigger
{
    /**
     * @param  class-string  $event
     * @param  array<string, Closure(Model): ?CarbonImmutable>  $anchorTimes  Declared anchors and how to read their time
     */
    public function __construct(
        private readonly string $key = 'ledger.entry_posted',
        private readonly string $module = 'ledger',
        private readonly string $event = EntryPosted::class,
        private readonly array $anchorTimes = [],
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'An entry is posted';
    }

    public function module(): string
    {
        return $this->module;
    }

    public function event(): string
    {
        return $this->event;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof EntryPosted ? User::query()->find($event->userId) : null;
    }

    public function anchors(): array
    {
        return array_keys($this->anchorTimes);
    }

    public function anchorLabel(string $anchor): string
    {
        return 'the meeting';
    }

    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable
    {
        return isset($this->anchorTimes[$anchor]) ? ($this->anchorTimes[$anchor])($subject) : null;
    }
}
