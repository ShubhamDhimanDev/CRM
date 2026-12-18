<?php

namespace Tests\Feature\Modules\Automation\Fixtures;

use App\Models\User;
use App\Modules\Automation\Contracts\Trigger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A test trigger: fired by `EntryPosted`, about the user the event names.
 */
final class TestTrigger implements Trigger
{
    /**
     * @param  class-string  $event
     */
    public function __construct(
        private readonly string $key = 'ledger.entry_posted',
        private readonly string $module = 'ledger',
        private readonly string $event = EntryPosted::class,
    ) {}

    public function key(): string
    {
        return $this->key;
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
        return [];
    }

    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable
    {
        return null;
    }
}
