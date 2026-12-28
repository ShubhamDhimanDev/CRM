<?php

use App\Modules\Platform\Actions\NextNumber;
use App\Modules\Platform\Contracts\NumberSequenceRegistry;
use App\Modules\Platform\Data\SequenceDefinition;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\ResetPeriod;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\NumberSequence;
use App\Modules\Platform\Models\Setting;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app(NumberSequenceRegistry::class)->register(new SequenceDefinition('platform.testing', 'Test documents', 'T-{SEQ:4}'));
});

function nextNumber(): string
{
    return DB::transaction(fn (): string => app(NextNumber::class)->handle('platform.testing'));
}

it('counts without gaps from 1, starting with the pattern of the module', function () {
    expect([nextNumber(), nextNumber(), nextNumber()])->toBe(['T-0001', 'T-0002', 'T-0003'])
        ->and(NumberSequence::query()->sole()->next_number)->toBe(4);
});

it('gives the number back when the document is not stored', function () {
    nextNumber();

    expect(fn () => DB::transaction(function (): void {
        app(NextNumber::class)->handle('platform.testing');

        throw new RuntimeException('The document could not be stored.');
    }))->toThrow(RuntimeException::class, 'The document could not be stored.');

    expect(nextNumber())->toBe('T-0002');
});

it('refuses to give a number outside a transaction', function () {
    DB::partialMock()->shouldReceive('transactionLevel')->andReturn(0);

    app(NextNumber::class)->handle('platform.testing');
})->throws(LogicException::class, 'inside the transaction');

it('keeps the counter of the install out of the audit log', function () {
    nextNumber();

    expect(AuditLog::query()->count())->toBe(0);
});

it('starts again in a new period of the install timezone', function (ResetPeriod $period, string $pattern, string $current, string $before, string $after, array $expected) {
    Setting::factory()->forGroup(RegionalSettings::class, ['timezone' => 'Australia/Sydney'])->create();
    NumberSequence::factory()->create(['key' => 'platform.testing', 'pattern' => $pattern, 'next_number' => 57, 'reset_period' => $period, 'current_period' => $current]);

    $this->travelTo($before);
    $last = nextNumber();
    $this->travelTo($after);

    expect([$last, nextNumber(), nextNumber()])->toBe($expected);
})->with([
    // Sydney is 11 hours ahead in summer, 10 in winter.
    'year' => [ResetPeriod::Yearly, '{YYYY}/{SEQ:3}', '2026', '2026-12-31 12:59:59', '2026-12-31 13:00:00', ['2026/057', '2027/001', '2027/002']],
    'month' => [ResetPeriod::Monthly, '{YY}{MM}-{SEQ}', '2026-06', '2026-06-30 13:59:59', '2026-06-30 14:00:00', ['2606-57', '2607-1', '2607-2']],
    'never' => [ResetPeriod::Never, '{YYYY}-{SEQ}', '2026', '2026-12-31 12:59:59', '2026-12-31 13:00:00', ['2026-57', '2027-58', '2027-59']],
]);

it('does not go back a period when a clock is behind', function () {
    NumberSequence::factory()->yearly('2027')->create(['key' => 'platform.testing', 'pattern' => '{YYYY}-{SEQ}', 'next_number' => 3]);
    $this->travelTo('2026-12-31 23:59:58');

    expect(nextNumber())->toBe('2027-3');
});

it('locks the counter before it reads it', function () {
    nextNumber();
    $queries = [];

    // SQLite has no row locks, so the lock is made visible in its SQL.
    if (DB::connection()->getDriverName() === 'sqlite') {
        DB::connection()->setQueryGrammar(new class(DB::connection()) extends SQLiteGrammar
        {
            protected function compileLock(Builder $query, $value): string
            {
                return $value === true ? '/* for update */' : '';
            }
        });
    }

    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    nextNumber();

    expect(implode("\n", $queries))->toMatch('/select \* from .number_sequences. where .* for update/');
});
