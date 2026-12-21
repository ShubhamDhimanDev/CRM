<?php

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Data\StepOffset;
use Carbon\CarbonImmutable;

/**
 * An offset from its stored form.
 *
 * @param  array<string, mixed>  $offset
 */
function offset(array $offset): StepOffset
{
    return StepOffset::fromArray([...['direction' => 'after', 'anchor' => 'trigger'], ...$offset]);
}

test('days keep the local wall-clock time across both DST changes of each hemisphere', function (string $timezone, string $anchor, int $days, string $expected) {
    $due = offset(['value' => $days, 'unit' => 'days'])->dueAt(CarbonImmutable::parse($anchor), $days, new Clock($timezone));

    expect($due->toIso8601String())->toBe($expected);
})->with([
    'New York spring forward: 10:00 EST to 10:00 EDT' => ['America/New_York', '2026-03-07T15:00:00Z', 3, '2026-03-10T14:00:00+00:00'],
    'New York fall back: 10:00 EDT to 10:00 EST' => ['America/New_York', '2026-10-31T14:00:00Z', 3, '2026-11-03T15:00:00+00:00'],
    'Sydney spring forward: 10:00 AEST to 10:00 AEDT' => ['Australia/Sydney', '2026-10-03T00:00:00Z', 3, '2026-10-05T23:00:00+00:00'],
    'Sydney fall back: 10:00 AEDT to 10:00 AEST' => ['Australia/Sydney', '2026-04-03T23:00:00Z', 3, '2026-04-07T00:00:00+00:00'],
]);

test('hours are elapsed time across a DST change', function (string $timezone, string $anchor, string $expected) {
    $due = offset(['value' => 24, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'booking.starts_at'])
        ->dueAt(CarbonImmutable::parse($anchor), 24, new Clock($timezone));

    expect($due->toIso8601String())->toBe($expected);
})->with([
    'New York spring forward' => ['America/New_York', '2026-03-08T14:00:00Z', '2026-03-07T14:00:00+00:00'],
    'Sydney fall back' => ['Australia/Sydney', '2026-04-05T23:00:00Z', '2026-04-04T23:00:00+00:00'],
]);

test('at sets the local time after the day arithmetic, also on a DST change day', function () {
    $due = offset(['value' => 1, 'unit' => 'days', 'at' => '09:00'])
        ->dueAt(CarbonImmutable::parse('2026-10-03T05:00:00Z'), 1, new Clock('Australia/Sydney'));

    expect($due->toIso8601String())->toBe('2026-10-03T22:00:00+00:00');
});

test('business days skip non-business days and weeks are seven calendar days', function () {
    $clock = new Clock('Europe/London');
    $friday = CarbonImmutable::parse('2026-12-18T10:00:00Z');

    expect(offset(['value' => 1, 'unit' => 'days', 'business_days' => true, 'at' => '09:00'])->dueAt($friday, 1, $clock)->toIso8601String())
        ->toBe('2026-12-21T09:00:00+00:00')
        ->and(offset(['value' => 1, 'unit' => 'days'])->dueAt($friday, 1, $clock)->toIso8601String())
        ->toBe('2026-12-19T10:00:00+00:00')
        ->and(offset(['value' => 2, 'unit' => 'weeks'])->dueAt($friday, 2, $clock)->toIso8601String())
        ->toBe('2027-01-01T10:00:00+00:00');
});

test('minutes are added to the instant', function () {
    $due = offset(['value' => 15, 'unit' => 'minutes'])->dueAt(CarbonImmutable::parse('2026-12-18T23:50:00Z'), 15, new Clock('UTC'));

    expect($due->toIso8601String())->toBe('2026-12-19T00:05:00+00:00');
});

test('the stored form is normalised, with a literal value or a setting reference', function () {
    expect(offset(['value' => 3, 'unit' => 'days'])->toArray())->toBe([
        'value' => 3,
        'unit' => 'days',
        'direction' => 'after',
        'anchor' => 'trigger',
        'at' => null,
        'business_days' => false,
    ])->and(offset(['value' => ['setting' => 'leads.escalation.minutes'], 'unit' => 'minutes'])->toArray()['value'])
        ->toBe(['setting' => 'leads.escalation.minutes']);
});
