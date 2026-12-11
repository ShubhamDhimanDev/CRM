<?php

use App\Models\User;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Queries\AuditLogQuery;
use Carbon\CarbonImmutable;

it('lists entries newest first with a cursor to the next page', function () {
    $entries = AuditLog::factory()->count(3)->create();

    $firstPage = app(AuditLogQuery::class)->paginate(perPage: 2);
    $secondPage = app(AuditLogQuery::class)->paginate(perPage: 2, cursor: $firstPage->nextCursor());

    expect($firstPage->pluck('id')->all())->toBe([$entries[2]->id, $entries[1]->id])
        ->and($secondPage->pluck('id')->all())->toBe([$entries[0]->id])
        ->and($secondPage->hasMorePages())->toBeFalse();
});

it('filters entries by the user who made them', function () {
    $asha = User::factory()->create();
    $ashaEntry = AuditLog::factory()->byUser($asha)->create();
    AuditLog::factory()->byUser(User::factory()->create())->create();
    AuditLog::factory()->create();

    $page = app(AuditLogQuery::class)->paginate(actorId: $asha->id);

    expect($page->pluck('id')->all())->toBe([$ashaEntry->id]);
});

it('filters entries by record type and by one record', function () {
    $dealOne = AuditLog::factory()->about('pipelines.deal', 1)->create();
    $dealTwo = AuditLog::factory()->about('pipelines.deal', 2)->create();
    AuditLog::factory()->about('contacts.contact', 1)->create();

    $byType = app(AuditLogQuery::class)->paginate(subjectType: 'pipelines.deal');
    $byRecord = app(AuditLogQuery::class)->paginate(subjectType: 'pipelines.deal', subjectId: 1);

    expect($byType->pluck('id')->all())->toBe([$dealTwo->id, $dealOne->id])
        ->and($byRecord->pluck('id')->all())->toBe([$dealOne->id]);
});

it('filters entries by event', function () {
    $won = AuditLog::factory()->create(['event' => 'pipelines.deal.won']);
    AuditLog::factory()->create(['event' => 'pipelines.deal.lost']);

    $page = app(AuditLogQuery::class)->paginate(event: 'pipelines.deal.won');

    expect($page->pluck('id')->all())->toBe([$won->id]);
});

it('filters entries by an inclusive date range to the millisecond', function () {
    AuditLog::factory()->occurredAt(CarbonImmutable::parse('2026-12-10 23:59:59.999'))->create();
    $first = AuditLog::factory()->occurredAt(CarbonImmutable::parse('2026-12-11 00:00:00.000'))->create();
    $last = AuditLog::factory()->occurredAt(CarbonImmutable::parse('2026-12-11 23:59:59.999'))->create();
    AuditLog::factory()->occurredAt(CarbonImmutable::parse('2026-12-12 00:00:00.000'))->create();

    $page = app(AuditLogQuery::class)->paginate(
        from: CarbonImmutable::parse('2026-12-11 00:00:00.000'),
        until: CarbonImmutable::parse('2026-12-11 23:59:59.999'),
    );

    expect($page->pluck('id')->all())->toBe([$last->id, $first->id]);
});

it('compares the date range in UTC whatever the timezone of the bounds', function () {
    $entry = AuditLog::factory()->occurredAt(CarbonImmutable::parse('2026-12-11 08:00:00.000', 'UTC'))->create();

    $page = app(AuditLogQuery::class)->paginate(
        from: CarbonImmutable::parse('2026-12-11 13:00:00.000', 'Asia/Kolkata'),
        until: CarbonImmutable::parse('2026-12-11 14:00:00.000', 'Asia/Kolkata'),
    );

    expect($page->pluck('id')->all())->toBe([$entry->id]);
});
