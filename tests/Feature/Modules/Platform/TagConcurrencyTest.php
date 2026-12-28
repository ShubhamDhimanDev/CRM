<?php

use App\Modules\Platform\Actions\DeleteTag;
use App\Modules\Platform\Actions\MergeTags;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Tag;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\MariaDbGrammar;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\Tags\IgnoresTagPivotWrites;

/*
|--------------------------------------------------------------------------
| Tags under concurrent changes (REV-0016 findings 1, 3 and 4)
|--------------------------------------------------------------------------
|
| SQLite has one writer and no row locks, so another request is simulated:
| its change runs just before a chosen query of the request under test, and
| the locks are read from the SQL that is sent. MySQL and MariaDB run the same
| simulation, on one connection.
|
*/

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

/**
 * Runs another request's change once, just before the first query that
 * contains the given SQL.
 */
function interleaveBefore(string $sql, Closure $change): void
{
    $done = false;

    DB::connection()->beforeExecuting(function (string $query) use ($sql, $change, &$done): void {
        if (! $done && str_contains($query, sqlInDialect($sql))) {
            $done = true;
            $change();
        }
    });
}

/**
 * Makes every write to the tag pivot affect no rows, like MySQL does for rows
 * a snapshot still shows but another request has already removed, and stops a
 * loop that never ends. The rows go with their tag, through the foreign key.
 */
function ignoreTagPivotWrites(): void
{
    $connection = DB::connection();

    $connection->setQueryGrammar(match ($connection->getDriverName()) {
        'mariadb' => new class($connection) extends MariaDbGrammar
        {
            use IgnoresTagPivotWrites;
        },
        'mysql' => new class($connection) extends MySqlGrammar
        {
            use IgnoresTagPivotWrites;
        },
        default => new class($connection) extends SQLiteGrammar
        {
            use IgnoresTagPivotWrites;
        },
    });

    $queries = 0;

    $connection->beforeExecuting(function () use (&$queries): void {
        if (++$queries > 100) {
            throw new RuntimeException('The loop does not end.');
        }
    });
}

it('ends a merge whose writes affect no rows', function (array $sourceOnly, array $both) {
    $source = Tag::factory()->named('V.I.P.')->create();
    $target = Tag::factory()->named('VIP')->create();

    foreach ([...$sourceOnly, ...$both] as $name) {
        ServiceJob::query()->create(['name' => $name])->syncTags(in_array($name, $both, true) ? ['V.I.P.', 'VIP'] : ['V.I.P.']);
    }

    ignoreTagPivotWrites();

    app(MergeTags::class)->handle(null, $source, $target);

    expect(Tag::query()->pluck('name')->all())->toBe(['VIP'])
        ->and(AuditLog::query()->where('event', 'platform.tag.merged')->sole()->context)
        ->toMatchArray(['records_moved' => 0, 'records_already_tagged' => 0]);
})->with([
    'moving rows' => [['One'], []],
    'removing rows whose record has the target' => [[], ['One']],
]);

it('ends a delete whose writes affect no rows', function () {
    $tag = Tag::factory()->named('VIP')->create();
    ServiceJob::query()->create(['name' => 'One'])->syncTags(['VIP']);

    ignoreTagPivotWrites();

    app(DeleteTag::class)->handle(null, $tag);

    expect(Tag::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'platform.tag.deleted')->sole()->context)->toBe(['records_untagged' => 0]);
});

it('merges and deletes tags on more records than one chunk', function () {
    $source = Tag::factory()->named('V.I.P.')->create();
    $target = Tag::factory()->named('VIP')->create();
    $records = MergeTags::CHUNK + 50;
    $rows = [];

    foreach (range(1, $records) as $id) {
        $rows[] = ['tag_id' => $source->id, 'taggable_type' => ServiceJob::ALIAS, 'taggable_id' => $id];
        $rows[] = ['tag_id' => $source->id, 'taggable_type' => ServiceJob::ALIAS, 'taggable_id' => $records + $id];
        $rows[] = ['tag_id' => $target->id, 'taggable_type' => ServiceJob::ALIAS, 'taggable_id' => $id];
    }

    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('taggables')->insert($chunk);
    }

    app(MergeTags::class)->handle(null, $source, $target);

    expect(DB::table('taggables')->where('tag_id', $target->id)->count())->toBe($records * 2)
        ->and(DB::table('taggables')->count())->toBe($records * 2)
        ->and(AuditLog::query()->where('event', 'platform.tag.merged')->sole()->context)
        ->toMatchArray(['records_moved' => $records, 'records_already_tagged' => $records]);

    app(DeleteTag::class)->handle(null, $target);

    expect(DB::table('taggables')->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'platform.tag.deleted')->sole()->context)->toBe(['records_untagged' => $records * 2]);
});

it('reports a tag that is deleted or merged while a record is tagged with it', function (string $before, Closure $change) {
    $fleet = Tag::factory()->named('Fleet')->create();
    $vip = Tag::factory()->named('VIP')->create();
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->syncTags(['Urgent']);
    $entries = AuditLog::query()->count();

    interleaveBefore($before, fn () => $change($vip, $fleet));

    expect(fn () => $job->syncTags(['VIP']))->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toBe(['tags' => ['The tags were changed by someone else at the same time. Reload and try again.']]);
    });

    expect($job->tags()->pluck('name')->all())->toBe(['Urgent'])
        ->and(AuditLog::query()->count())->toBe($entries);
})->with([
    'deleted before the pivot is written' => ['delete from "taggables"', fn (Tag $vip) => DB::table('tags')->delete($vip->id)],
    'deleted just before it is attached' => ['insert into "taggables"', fn (Tag $vip) => DB::table('tags')->delete($vip->id)],
    'merged just before it is attached' => ['insert into "taggables"', fn (Tag $vip, Tag $fleet) => app(MergeTags::class)->handle(null, $vip, $fleet)],
]);

it('refuses to save over a tag of the record that was merged away meanwhile', function () {
    $source = Tag::factory()->named('V.I.P.')->create();
    $target = Tag::factory()->named('VIP')->create();
    Tag::factory()->named('Fleet')->create();
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->syncTags(['V.I.P.']);

    interleaveBefore('"normalized_name" in', fn () => app(MergeTags::class)->handle(null, $source, $target));

    expect(fn () => $job->attachTags(['Fleet']))->toThrow(ValidationException::class, 'changed by someone else');
});

it('takes the record lock before it reads the tags, so a save that finished first is seen', function () {
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->syncTags(['a']);

    interleaveBefore('from "testing_service_jobs"', fn () => ServiceJob::query()->withoutGlobalScopes()->findOrFail($job->id)->attachTags(['z']));

    expect($job->syncTags(['c']))->toBe(['added' => ['c'], 'removed' => ['a', 'z']])
        ->and($job->tags()->pluck('name')->all())->toBe(['c'])
        ->and(AuditLog::query()->where('event', 'testing.service_job.tags_changed')->latest('id')->first()?->diff)
        ->toBe(['before' => ['tags' => ['a', 'z']], 'after' => ['tags' => ['c']]]);
});

it('locks the record, then the tags it uses, before it writes', function () {
    Tag::factory()->named('VIP')->create();
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->syncTags(['Urgent']);

    if (DB::getDriverName() === 'sqlite') {
        DB::connection()->setQueryGrammar(new class(DB::connection()) extends SQLiteGrammar
        {
            protected function compileLock(Builder $query, $value): string
            {
                return $value === true ? '/* for update */' : '/* lock in share mode */';
            }
        });
    }

    DB::enableQueryLog();

    $job->syncTags(['VIP']);

    $queries = array_column(DB::getQueryLog(), 'query');
    $position = fn (string $pattern): int|false => array_find_key($queries, fn (string $query): bool => preg_match(sqlInDialect($pattern), $query) === 1) ?? false;

    expect($position('#from "testing_service_jobs".* for update#'))->toBe(0)
        ->and($position('#from "tags".* share#'))->toBeInt()
        ->and($position('#from "tags".* share#'))->toBeLessThan($position('#^delete from "taggables"#'))
        ->and($position('#^delete from "taggables"#'))->toBeLessThan($position('#^insert into "taggables"#'));
});
