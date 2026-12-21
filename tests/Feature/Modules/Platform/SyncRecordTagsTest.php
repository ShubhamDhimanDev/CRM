<?php

use App\Modules\Platform\Actions\SyncRecordTags;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

/**
 * The record's tag names, freshly loaded.
 *
 * @return list<string>
 */
function tagNamesOf(ServiceJob $job): array
{
    return $job->tags()->pluck('name')->all();
}

it('tags a record, creating missing tags in the shared vocabulary, and audits the change', function () {
    $admin = adminUser();
    $vip = Tag::factory()->named('VIP')->create();
    $job = ServiceJob::query()->create(['name' => 'Service']);

    $changes = $job->syncTags(['  vip ', 'Fleet   account', 'FLEET ACCOUNT'], $admin);

    expect($changes)->toBe(['added' => ['VIP', 'Fleet account'], 'removed' => []])
        ->and(tagNamesOf($job))->toBe(['Fleet account', 'VIP'])
        ->and(Tag::query()->count())->toBe(2)
        ->and(Tag::query()->where('normalized_name', 'fleet account')->sole()->created_by)->toBe($admin->id)
        ->and(DB::table('taggables')->where('tag_id', $vip->id)->value('created_at'))->not->toBeNull();

    $created = AuditLog::query()->where('event', 'platform.tag.created')->sole();
    $changed = AuditLog::query()->where('event', 'testing.service_job.tags_changed')->sole();

    expect($created->subject_type)->toBe('platform.tag')
        ->and($created->diff)->toBe(['before' => [], 'after' => ['name' => 'Fleet account']])
        ->and($changed->actor_id)->toBe($admin->id)
        ->and($changed->subject_id)->toBe($job->id)
        ->and($changed->diff)->toBe(['before' => ['tags' => []], 'after' => ['tags' => ['Fleet account', 'VIP']]])
        ->and($changed->context)->toBe(['added' => ['VIP', 'Fleet account'], 'removed' => []]);
});

it('replaces, adds and removes tags', function () {
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->syncTags(['VIP', 'Fleet']);

    expect($job->syncTags(['fleet', 'Urgent']))->toBe(['added' => ['Urgent'], 'removed' => ['VIP']])
        ->and($job->attachTags(['VIP', 'urgent']))->toBe(['added' => ['VIP'], 'removed' => []])
        ->and($job->detachTags(['URGENT', 'never used']))->toBe(['added' => [], 'removed' => ['Urgent']])
        ->and(tagNamesOf($job))->toBe(['Fleet', 'VIP'])
        ->and(AuditLog::query()->where('event', 'testing.service_job.tags_changed')->latest('id')->first()?->diff)
        ->toBe(['before' => ['tags' => ['Fleet', 'Urgent', 'VIP']], 'after' => ['tags' => ['Fleet', 'VIP']]]);
});

it('keeps tags whose names are numbers apart', function () {
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->syncTags(['2025']);

    expect($job->attachTags(['2026', '7']))->toBe(['added' => ['2026', '7'], 'removed' => []])
        ->and(Tag::query()->orderBy('id')->pluck('normalized_name')->all())->toBe(['2025', '2026', '7'])
        ->and($job->detachTags(['2025']))->toBe(['added' => [], 'removed' => ['2025']])
        ->and($job->syncTags(['2026']))->toBe(['added' => [], 'removed' => ['7']])
        ->and(tagNamesOf($job))->toBe(['2026']);
});

it('records nothing when the tags do not change', function () {
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->syncTags(['VIP']);
    $entries = AuditLog::query()->count();

    expect($job->syncTags(['vip']))->toBe(['added' => [], 'removed' => []])
        ->and($job->attachTags([]))->toBe(['added' => [], 'removed' => []])
        ->and(AuditLog::query()->count())->toBe($entries);
});

it('shares tags across records and record types without mixing records with the same id', function () {
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $other = ServiceJob::query()->create(['name' => 'Other']);

    $job->syncTags(['VIP']);
    $other->syncTags(['vip', 'Fleet']);
    $job->syncTags([]);

    expect(Tag::query()->count())->toBe(2)
        ->and(tagNamesOf($job))->toBe([])
        ->and(tagNamesOf($other))->toBe(['Fleet', 'VIP']);
});

it('refuses invalid tag names', function (array $names, string $errorKey) {
    $job = ServiceJob::query()->create(['name' => 'Service']);

    expect(fn () => $job->syncTags($names))->toThrow(function (ValidationException $exception) use ($errorKey): void {
        expect($exception->errors())->toHaveKey($errorKey);
    });

    expect(Tag::query()->count())->toBe(0);
})->with([
    'a blank name' => [['VIP', '   '], 'tags.1'],
    'a name over 50 characters' => [[str_repeat('a', 51)], 'tags.0'],
    'a name over 50 characters once lower-cased' => [[str_repeat('İ', 30)], 'tags.0'],
    'a name that is not a string' => [[12], 'tags.0'],
    'too many names' => [array_map(fn (int $i): string => "tag {$i}", range(1, 51)), 'tags'],
]);

it('refuses a record that cannot be tagged', function () {
    expect(fn () => app(SyncRecordTags::class)->handle(Site::query()->create(['name' => 'Depot']), ['VIP']))
        ->toThrow(LogicException::class, 'does not use App\Modules\Platform\Contracts\Concerns\HasTags')
        ->and(fn () => (new ServiceJob(['name' => 'Unsaved']))->syncTags(['VIP']))
        ->toThrow(LogicException::class, 'Save the record before its tags.');
});

it('filters a list by tag', function (FilterOperator $operator, array $tags, array $expected) {
    $vip = Tag::factory()->named('VIP')->create();
    $fleet = Tag::factory()->named('Fleet')->create();

    foreach (['Alpha' => ['VIP', 'Fleet'], 'Bravo' => ['VIP'], 'Charlie' => ['Fleet'], 'Delta' => []] as $name => $names) {
        ServiceJob::query()->create(['name' => $name])->syncTags($names);
    }

    $ids = array_map(fn (string $tag): int => ['vip' => $vip->id, 'fleet' => $fleet->id][$tag], $tags);

    expect(ServiceJob::query()->whereTags($operator, $ids)->orderBy('id')->pluck('name')->all())->toBe($expected);
})->with([
    'has any of' => [FilterOperator::HasAnyOf, ['vip'], ['Alpha', 'Bravo']],
    'has all of' => [FilterOperator::HasAllOf, ['vip', 'fleet'], ['Alpha']],
    'has none of' => [FilterOperator::HasNoneOf, ['vip'], ['Charlie', 'Delta']],
    'no tags' => [FilterOperator::Empty, [], ['Delta']],
    'any tag' => [FilterOperator::NotEmpty, [], ['Alpha', 'Bravo', 'Charlie']],
]);

it('refuses a tag filter it cannot apply', function (FilterOperator $operator, array $ids, string $message) {
    expect(fn () => ServiceJob::query()->whereTags($operator, $ids)->get())->toThrow(InvalidArgumentException::class, $message);
})->with([
    'an unsupported operator' => [FilterOperator::Equals, [1], 'Tags cannot be filtered with the [equals] operator.'],
    'no tag ids' => [FilterOperator::HasAnyOf, [], 'A tag filter needs a list of positive tag ids.'],
    'a tag id that is not an integer' => [FilterOperator::HasAnyOf, ['1'], 'A tag filter needs a list of positive tag ids.'],
]);

it('keeps tags on soft delete and detaches them on force delete', function () {
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->syncTags(['VIP']);

    $job->delete();

    expect(DB::table('taggables')->count())->toBe(1);

    $job->forceDelete();

    expect(DB::table('taggables')->count())->toBe(0)
        ->and(Tag::query()->count())->toBe(1);
});

it('eager-loads the tags of a page of records in one query', function () {
    foreach (['One', 'Two', 'Three'] as $name) {
        ServiceJob::query()->create(['name' => $name])->syncTags(['VIP', $name]);
    }

    DB::enableQueryLog();
    $jobs = ServiceJob::query()->with('tags')->orderBy('id')->get();

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and($jobs->map(fn (ServiceJob $job): array => $job->tags->pluck('name')->all())->all())
        ->toBe([['One', 'VIP'], ['Two', 'VIP'], ['Three', 'VIP']]);
});
