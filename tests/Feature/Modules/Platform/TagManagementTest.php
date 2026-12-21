<?php

use App\Modules\Platform\Actions\DeleteTag;
use App\Modules\Platform\Actions\MergeTags;
use App\Modules\Platform\Actions\RenameTag;
use App\Modules\Platform\Actions\SetTagColour;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Tag;
use App\Modules\Platform\Queries\TagSearch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

it('renames a tag and audits the change', function () {
    $admin = adminUser();
    $tag = Tag::factory()->named('vip')->create();

    $renamed = app(RenameTag::class)->handle($admin, $tag, '  Very  important ');

    expect($renamed->name)->toBe('Very important')
        ->and($renamed->normalized_name)->toBe('very important')
        ->and(AuditLog::query()->sole())
        ->event->toBe('platform.tag.renamed')
        ->actor_id->toBe($admin->id)
        ->diff->toBe(['before' => ['name' => 'vip'], 'after' => ['name' => 'Very important']]);
});

it('allows a change of case only and records nothing when the name stays', function () {
    $tag = Tag::factory()->named('vip')->create();

    app(RenameTag::class)->handle(null, $tag, 'VIP');
    app(RenameTag::class)->handle(null, $tag, ' VIP ');

    expect($tag->fresh()?->name)->toBe('VIP')
        ->and(AuditLog::query()->count())->toBe(1);
});

it('refuses a rename to a name another tag has or an invalid name', function (string $name, string $errorKey) {
    Tag::factory()->named('Fleet')->create();
    $tag = Tag::factory()->named('VIP')->create();

    expect(fn () => app(RenameTag::class)->handle(null, $tag, $name))->toThrow(function (ValidationException $exception) use ($errorKey): void {
        expect($exception->errors())->toHaveKey($errorKey);
    });

    expect($tag->fresh()?->name)->toBe('VIP')
        ->and(AuditLog::query()->count())->toBe(0);
})->with([
    'another tag in another case' => ['FLEET', 'name'],
    'a blank name' => ['  ', 'name'],
    'a name over 50 characters' => [str_repeat('a', 51), 'name'],
    'a name over 50 characters once lower-cased' => [str_repeat('İ', 30), 'name'],
]);

it('sets and clears a tag colour and audits each change', function () {
    $tag = Tag::factory()->named('VIP')->create();

    app(SetTagColour::class)->handle(null, $tag, '#ff0000');
    app(SetTagColour::class)->handle(null, $tag, '#FF0000');
    app(SetTagColour::class)->handle(null, $tag, null);

    expect($tag->fresh()?->colour)->toBeNull()
        ->and(AuditLog::query()->where('event', 'platform.tag.colour_changed')->orderBy('id')->pluck('diff')->all())->toBe([
            ['before' => ['colour' => null], 'after' => ['colour' => '#FF0000']],
            ['before' => ['colour' => '#FF0000'], 'after' => ['colour' => null]],
        ]);
});

it('refuses a colour that is not #RRGGBB', function () {
    $tag = Tag::factory()->named('VIP')->create();

    expect(fn () => app(SetTagColour::class)->handle(null, $tag, 'red'))->toThrow(ValidationException::class);
});

it('merges a tag into another, skipping records that already have the target', function () {
    $source = Tag::factory()->named('V.I.P.')->create();
    $target = Tag::factory()->named('VIP')->create();
    $both = ServiceJob::query()->create(['name' => 'Both']);
    $sourceOnly = ServiceJob::query()->create(['name' => 'Source only']);
    $both->syncTags(['V.I.P.', 'VIP']);
    $sourceOnly->syncTags(['V.I.P.']);

    app(MergeTags::class)->handle(null, $source, $target);

    expect(Tag::query()->pluck('name')->all())->toBe(['VIP'])
        ->and($both->tags()->pluck('name')->all())->toBe(['VIP'])
        ->and($sourceOnly->tags()->pluck('name')->all())->toBe(['VIP'])
        ->and(DB::table('taggables')->count())->toBe(2)
        ->and(AuditLog::query()->where('event', 'platform.tag.merged')->sole())
        ->subject_id->toBe($target->id)
        ->context->toBe([
            'source' => ['id' => $source->id, 'name' => 'V.I.P.', 'colour' => null],
            'records_moved' => 1,
            'records_already_tagged' => 1,
        ]);
});

it('refuses to merge a tag into itself', function () {
    $tag = Tag::factory()->create();

    expect(fn () => app(MergeTags::class)->handle(null, $tag, $tag))->toThrow(ValidationException::class);
});

it('deletes a tag, detaches it from every record and audits it', function () {
    $tag = Tag::factory()->named('VIP')->coloured('#00FF00')->create();
    $kept = Tag::factory()->named('Fleet')->create();

    foreach (['One', 'Two'] as $name) {
        ServiceJob::query()->create(['name' => $name])->syncTags(['VIP', 'Fleet']);
    }

    app(DeleteTag::class)->handle(null, $tag);

    expect(Tag::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(DB::table('taggables')->pluck('tag_id')->unique()->values()->all())->toBe([$kept->id])
        ->and(AuditLog::query()->where('event', 'platform.tag.deleted')->sole())
        ->diff->toBe(['before' => ['name' => 'VIP', 'colour' => '#00FF00'], 'after' => []])
        ->context->toBe(['records_untagged' => 2]);
});

it('suggests tags by name prefix, ignoring case and treating wildcards literally', function () {
    foreach (['Fleet', 'fleet manager', 'VIP', '50% off', '50 off'] as $name) {
        Tag::factory()->named($name)->create();
    }

    $search = app(TagSearch::class);

    expect($search->search('FLE')->pluck('name')->all())->toBe(['Fleet', 'fleet manager'])
        ->and($search->search('50%')->pluck('name')->all())->toBe(['50% off'])
        ->and($search->search('', 2)->pluck('name')->all())->toBe(['50 off', '50% off'])
        ->and($search->search('f', 500))->toHaveCount(2);
});
