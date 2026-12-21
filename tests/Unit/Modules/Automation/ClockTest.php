<?php

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Enums\OffsetUnit;
use Carbon\CarbonImmutable;
use Carbon\FactoryImmutable;

/*
| Every expected instant is written out in UTC. The DST dates are the 2026
| transitions: New York springs forward on 8 March (02:00 -> 03:00) and
| falls back on 1 November (02:00 -> 01:00); Sydney springs forward on
| 4 October (02:00 -> 03:00) and falls back on 5 April (03:00 -> 02:00).
| Santiago changes at midnight: 6 September starts at 01:00, and the last
| hour of 4 April happens twice.
*/

test('a local time is converted to UTC with the offset of that date', function (string $timezone, string $date, string $time, string $expected) {
    expect((new Clock($timezone))->atLocalTime($date, $time)->toIso8601String())->toBe($expected);
})->with([
    'New York in winter' => ['America/New_York', '2026-01-15', '09:00', '2026-01-15T14:00:00+00:00'],
    'New York in summer' => ['America/New_York', '2026-07-15', '09:00', '2026-07-15T13:00:00+00:00'],
    'Sydney in summer' => ['Australia/Sydney', '2026-01-15', '09:00', '2026-01-14T22:00:00+00:00'],
    'Sydney in winter' => ['Australia/Sydney', '2026-07-15', '09:00', '2026-07-14T23:00:00+00:00'],
    'Kolkata, without DST, in January' => ['Asia/Kolkata', '2026-01-15', '09:00', '2026-01-15T03:30:00+00:00'],
    'Kolkata, without DST, in July' => ['Asia/Kolkata', '2026-07-15', '09:00', '2026-07-15T03:30:00+00:00'],
]);

test('a local time skipped by the spring-forward change moves to the first valid minute', function (string $timezone, string $date, string $expected) {
    expect((new Clock($timezone))->atLocalTime($date, '02:30')->toIso8601String())->toBe($expected);
})->with([
    'New York' => ['America/New_York', '2026-03-08', '2026-03-08T07:00:00+00:00'],
    'Sydney' => ['Australia/Sydney', '2026-10-04', '2026-10-03T16:00:00+00:00'],
]);

test('a local time repeated by the fall-back change is its first occurrence', function (string $timezone, string $date, string $time, string $expected) {
    expect((new Clock($timezone))->atLocalTime($date, $time)->toIso8601String())->toBe($expected);
})->with([
    'New York' => ['America/New_York', '2026-11-01', '01:30', '2026-11-01T05:30:00+00:00'],
    'Sydney' => ['Australia/Sydney', '2026-04-05', '02:30', '2026-04-04T15:30:00+00:00'],
    'London' => ['Europe/London', '2026-10-25', '01:30', '2026-10-25T00:30:00+00:00'],
]);

test('the bounds of a local day span 23 or 25 hours on a DST change day', function (string $timezone, string $date, string $start, string $end) {
    [$from, $to] = (new Clock($timezone))->localDayBounds($date);

    expect($from->toIso8601String())->toBe($start)
        ->and($to->toIso8601String())->toBe($end);
})->with([
    'Sydney spring forward' => ['Australia/Sydney', '2026-10-04', '2026-10-03T14:00:00+00:00', '2026-10-04T13:00:00+00:00'],
    'New York fall back' => ['America/New_York', '2026-11-01', '2026-11-01T04:00:00+00:00', '2026-11-02T05:00:00+00:00'],
    'Santiago spring forward at midnight' => ['America/Santiago', '2026-09-06', '2026-09-06T04:00:00+00:00', '2026-09-07T03:00:00+00:00'],
    'Santiago fall back at midnight' => ['America/Santiago', '2026-04-04', '2026-04-04T03:00:00+00:00', '2026-04-05T04:00:00+00:00'],
]);

test('the local date of an instant is taken in the install timezone', function () {
    $clock = new Clock('Australia/Sydney');

    expect($clock->localDate(CarbonImmutable::parse('2026-07-14T23:30:00Z')))->toBe('2026-07-15');
});

test('business days count only the configured weekdays in both directions', function (string $date, int $days, string $expected) {
    expect((new Clock('UTC', [1, 2, 3, 4, 5]))->addBusinessDays($date, $days))->toBe($expected);
})->with([
    'Friday plus one' => ['2026-12-18', 1, '2026-12-21'],
    'Saturday plus three' => ['2026-12-19', 3, '2026-12-23'],
    'Monday minus one' => ['2026-12-21', -1, '2026-12-18'],
    'Friday plus ten' => ['2026-12-18', 10, '2027-01-01'],
    'Saturday plus five' => ['2026-12-19', 5, '2026-12-25'],
    'Sunday minus five' => ['2026-12-20', -5, '2026-12-14'],
    'Wednesday minus eight' => ['2026-12-23', -8, '2026-12-11'],
    'zero keeps the date' => ['2026-12-19', 0, '2026-12-19'],
]);

test('the largest number of business days gives the right date in both directions', function (int $days, string $expected) {
    expect((new Clock('UTC', [1, 2, 3, 4, 5]))->addBusinessDays('2026-12-18', $days))->toBe($expected);
})->with([
    'later' => [OffsetUnit::Days->maxValue(), '2040-12-14'],
    'earlier' => [-OffsetUnit::Days->maxValue(), '2012-12-21'],
]);

/**
 * How many dates Carbon formats while the callback runs: a measure of the
 * work done that is the same on every machine.
 */
function countFormattedDates(Closure $callback): int
{
    $count = 0;
    $factory = FactoryImmutable::getDefaultInstance();
    $factory->mergeSettings(['formatFunction' => function (string $format) use (&$count): string {
        $count++;

        return debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 2)[1]['object']->rawFormat($format);
    }]);

    try {
        $callback();
    } finally {
        $factory->mergeSettings(['formatFunction' => null]);
    }

    return $count;
}

test('counting the largest number of business days takes no more work than counting one week', function () {
    $clock = new Clock('UTC', [1, 2, 3, 4, 5]);

    $oneWeek = countFormattedDates(fn () => $clock->addBusinessDays('2026-12-18', 5));
    $largest = countFormattedDates(fn () => $clock->addBusinessDays('2026-12-18', OffsetUnit::Days->maxValue()));

    expect($oneWeek)->toBeGreaterThan(0)
        ->and($largest)->toBe($oneWeek);
});

test('a business day follows the configured weekdays', function () {
    $clock = new Clock('UTC', [7, 1, 2, 3, 4]);

    expect($clock->isBusinessDay('2026-12-20'))->toBeTrue()
        ->and($clock->isBusinessDay('2026-12-18'))->toBeFalse();
});

test('an unknown timezone is refused', function () {
    new Clock('Mars/Olympus_Mons');
})->throws(InvalidArgumentException::class, 'Unknown timezone [Mars/Olympus_Mons].');

test('a malformed time of day is refused', function () {
    (new Clock('UTC'))->atLocalTime('2026-12-18', '9am');
})->throws(InvalidArgumentException::class);
