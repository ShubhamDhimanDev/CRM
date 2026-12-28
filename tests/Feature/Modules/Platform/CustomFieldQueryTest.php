<?php

use App\Models\User;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\Tag;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(function () {
    CustomFieldFixtures::setUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));

    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(decimals: 2)->create(['key' => 'mileage']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->date()->create(['key' => 'due_on']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'medium', 'large'])->create(['key' => 'size']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect(['red', 'green', 'blue'])->create(['key' => 'colours']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->boolean()->create(['key' => 'warranty']);

    $jobs = [
        'Alpha' => ['registration' => 'AB12 CDE', 'mileage' => '1500.5', 'due_on' => '2026-12-15', 'size' => 'small', 'colours' => ['red', 'blue'], 'warranty' => true],
        'Bravo' => ['registration' => 'ab99 xyz', 'mileage' => '20', 'due_on' => '2026-12-10', 'size' => 'large', 'colours' => ['red'], 'warranty' => false],
        'Charlie' => ['registration' => '50%_off', 'mileage' => '99999999999999.5', 'due_on' => '2026-12-21', 'size' => 'medium', 'colours' => ['green']],
        'Delta' => [],
    ];

    foreach ($jobs as $name => $values) {
        ServiceJob::query()->create(['name' => $name])->saveCustomFields($values);
    }
});

afterEach(fn () => CustomFieldFixtures::tearDown());

/**
 * The names of the matching service jobs, in id order.
 *
 * @param  Builder<ServiceJob>  $query
 * @return list<string>
 */
function serviceJobNames(Builder $query): array
{
    return $query->pluck('name')->all();
}

it('filters by every operator of the core types', function (string $key, FilterOperator $operator, mixed $value, array $expected) {
    $query = ServiceJob::query()->whereCustomField($key, $operator, $value)->orderBy('id');

    expect(serviceJobNames($query))->toBe($expected);
})->with([
    'text equals, ignoring case' => ['registration', FilterOperator::Equals, 'AB99 XYZ', ['Bravo']],
    'text contains' => ['registration', FilterOperator::Contains, '12', ['Alpha']],
    'text starts with, ignoring case' => ['registration', FilterOperator::StartsWith, 'AB', ['Alpha', 'Bravo']],
    'text with escaped wildcards' => ['registration', FilterOperator::Contains, '%_', ['Charlie']],
    'text underscore is not a wildcard' => ['registration', FilterOperator::StartsWith, 'a_', []],
    'text empty' => ['registration', FilterOperator::Empty, null, ['Delta']],
    'text not empty' => ['registration', FilterOperator::NotEmpty, null, ['Alpha', 'Bravo', 'Charlie']],
    'number equals' => ['mileage', FilterOperator::Equals, '1500.50', ['Alpha']],
    'number not equals includes empty' => ['mileage', FilterOperator::NotEquals, 20, ['Alpha', 'Charlie', 'Delta']],
    'number less than' => ['mileage', FilterOperator::LessThan, '1500.5', ['Bravo']],
    'number at most' => ['mileage', FilterOperator::LessThanOrEqual, '1500.5', ['Alpha', 'Bravo']],
    'number greater than' => ['mileage', FilterOperator::GreaterThan, 20, ['Alpha', 'Charlie']],
    'number at least' => ['mileage', FilterOperator::GreaterThanOrEqual, '99999999999999.5', ['Charlie']],
    'number between, inclusive' => ['mileage', FilterOperator::Between, ['20', '1500.5'], ['Alpha', 'Bravo']],
    'number empty' => ['mileage', FilterOperator::Empty, null, ['Delta']],
    'date on' => ['due_on', FilterOperator::On, '2026-12-10', ['Bravo']],
    'date before' => ['due_on', FilterOperator::Before, '2026-12-15', ['Bravo']],
    'date after' => ['due_on', FilterOperator::After, '2026-12-15', ['Charlie']],
    'date between, inclusive' => ['due_on', FilterOperator::Between, ['2026-12-10', '2026-12-15'], ['Alpha', 'Bravo']],
    'date today' => ['due_on', FilterOperator::Today, null, ['Alpha']],
    'date in the last 6 days' => ['due_on', FilterOperator::LastDays, 6, ['Alpha', 'Bravo']],
    'date in the last 5 days' => ['due_on', FilterOperator::LastDays, '5', ['Alpha']],
    'date in the next 7 days' => ['due_on', FilterOperator::NextDays, 7, ['Alpha', 'Charlie']],
    'date in the next 6 days' => ['due_on', FilterOperator::NextDays, 6, ['Alpha']],
    'date not empty' => ['due_on', FilterOperator::NotEmpty, null, ['Alpha', 'Bravo', 'Charlie']],
    'select is' => ['size', FilterOperator::Equals, 'large', ['Bravo']],
    'select is exact' => ['size', FilterOperator::Equals, 'LARGE', []],
    'select is not includes empty' => ['size', FilterOperator::NotEquals, 'large', ['Alpha', 'Charlie', 'Delta']],
    'select is any of' => ['size', FilterOperator::IsAnyOf, ['small', 'medium'], ['Alpha', 'Charlie']],
    'select empty' => ['size', FilterOperator::Empty, null, ['Delta']],
    'multi-select has any of' => ['colours', FilterOperator::HasAnyOf, ['blue', 'green'], ['Alpha', 'Charlie']],
    'multi-select has all of' => ['colours', FilterOperator::HasAllOf, ['red', 'blue'], ['Alpha']],
    'multi-select has none of includes empty' => ['colours', FilterOperator::HasNoneOf, ['red'], ['Charlie', 'Delta']],
    'multi-select empty' => ['colours', FilterOperator::Empty, null, ['Delta']],
    'multi-select not empty' => ['colours', FilterOperator::NotEmpty, null, ['Alpha', 'Bravo', 'Charlie']],
    'boolean is true' => ['warranty', FilterOperator::IsTrue, null, ['Alpha']],
    'boolean is false, not empty' => ['warranty', FilterOperator::IsFalse, null, ['Bravo']],
    'boolean empty' => ['warranty', FilterOperator::Empty, null, ['Charlie', 'Delta']],
]);

it('combines several custom field filters with AND', function () {
    $query = ServiceJob::query()
        ->whereCustomField('colours', FilterOperator::HasAnyOf, ['red'])
        ->whereCustomField('mileage', FilterOperator::GreaterThan, 100)
        ->orderBy('id');

    expect(serviceJobNames($query))->toBe(['Alpha']);
});

it('resolves relative dates in the install timezone', function () {
    app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['timezone' => 'Pacific/Kiritimati']);

    $query = ServiceJob::query()->whereCustomField('due_on', FilterOperator::Today, null);

    expect(serviceJobNames($query))->toBe([]);

    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));

    expect(serviceJobNames(ServiceJob::query()->whereCustomField('due_on', FilterOperator::Today, null)))->toBe(['Charlie']);
});

it('matches only values of the queried record type', function () {
    CustomField::factory()->forEntity(Site::ALIAS)->text()->create(['key' => 'registration']);
    app(CustomFields::class)->forget();

    $jobIds = ServiceJob::query()->pluck('id', 'name');

    foreach (['North' => 'Alpha', 'South' => 'Bravo', 'East' => 'Charlie', 'West' => 'Delta'] as $name => $jobWithSameId) {
        Site::query()->create(['id' => $jobIds[$jobWithSameId], 'name' => $name])->saveCustomFields(['registration' => 'AB12 CDE']);
    }

    expect(serviceJobNames(ServiceJob::query()->whereCustomField('registration', FilterOperator::Empty)))->toBe(['Delta'])
        ->and(serviceJobNames(ServiceJob::query()->whereCustomField('registration', FilterOperator::Equals, 'AB12 CDE')))->toBe(['Alpha'])
        ->and(Site::query()->whereCustomField('registration', FilterOperator::NotEmpty)->count())->toBe(4);
});

it('sorts by a custom field with records without a value last in both directions', function (string $key, string $direction, array $expected) {
    expect(serviceJobNames(ServiceJob::query()->orderByCustomField($key, $direction)))->toBe($expected);
})->with([
    'text ascending' => ['registration', 'asc', ['Charlie', 'Alpha', 'Bravo', 'Delta']],
    'number ascending' => ['mileage', 'asc', ['Bravo', 'Alpha', 'Charlie', 'Delta']],
    'number descending' => ['mileage', 'desc', ['Charlie', 'Alpha', 'Bravo', 'Delta']],
    'date ascending' => ['due_on', 'asc', ['Bravo', 'Alpha', 'Charlie', 'Delta']],
    'date descending' => ['due_on', 'desc', ['Charlie', 'Alpha', 'Bravo', 'Delta']],
    'boolean descending' => ['warranty', 'desc', ['Alpha', 'Bravo', 'Delta', 'Charlie']],
]);

it('keeps the records own columns when sorting', function () {
    $alpha = ServiceJob::query()->orderByCustomField('mileage', 'desc')->get()->firstWhere('name', 'Alpha');

    expect($alpha?->id)->toBe(ServiceJob::query()->where('name', 'Alpha')->value('id'))
        ->and($alpha?->name)->toBe('Alpha');
});

it('cursor-paginates a custom field sort, ties broken by the primary key', function (string $direction, array $expected) {
    foreach (['Echo', 'Foxtrot'] as $name) {
        ServiceJob::query()->create(['name' => $name])->saveCustomFields(['mileage' => '20']);
    }

    $names = [];
    $cursor = null;
    $pages = 0;

    do {
        $page = ServiceJob::query()->orderByCustomField('mileage', $direction)->cursorPaginate(2, cursor: $cursor);
        $names = [...$names, ...$page->pluck('name')->all()];
        $cursor = $page->nextCursor();
    } while ($cursor !== null && ++$pages < 5);

    expect($names)->toBe($expected);
})->with([
    'ascending' => ['asc', ['Bravo', 'Echo', 'Foxtrot', 'Alpha', 'Charlie', 'Delta']],
    'descending' => ['desc', ['Charlie', 'Alpha', 'Foxtrot', 'Echo', 'Bravo', 'Delta']],
]);

it('sorts and paginates next to conditions on unqualified columns', function (string $key) {
    $alpha = ServiceJob::query()->where('name', 'Alpha')->value('id');
    $query = fn () => ServiceJob::query()
        ->where('id', '>', $alpha)
        ->where('created_at', '<=', now())
        ->whereNotNull('updated_at')
        ->orderByCustomField($key, 'desc');

    $first = $query()->cursorPaginate(2);
    $second = $query()->cursorPaginate(2, cursor: $first->nextCursor());

    expect([...$first->pluck('name'), ...$second->pluck('name')])->toEqualCanonicalizing(['Bravo', 'Charlie', 'Delta'])
        ->and($query()->count())->toBe(3);
})->with(['registration', 'mileage', 'due_on', 'size', 'warranty']);

it('never shows records outside the users visibility when filters, tags and a sort are combined', function (string $scope, array $expected) {
    registerAccessTestPermissions();
    $user = userWithPermissions(["testing.deal.view.{$scope}"]);
    $colleague = User::factory()->create();
    $team = Team::factory()->withMembers([$user, $colleague])->create();
    $otherTeam = Team::factory()->create();
    $vip = Tag::factory()->named('VIP')->create();

    $jobs = [
        'Own low' => [$user, $team, '10', ['VIP']],
        'Own high' => [$user, $team, '30', ['VIP']],
        'Own without the tag' => [$user, $team, '20', []],
        'Own without a match' => [$user, $team, '900', ['VIP']],
        'Team' => [$colleague, $team, '15', ['VIP']],
        'Other team' => [User::factory()->create(), $otherTeam, '25', ['VIP']],
    ];

    foreach ($jobs as $name => [$owner, $jobTeam, $mileage, $tags]) {
        $job = ServiceJob::query()->create(['name' => $name, 'owner_id' => $owner->id, 'team_id' => $jobTeam->id]);
        $job->saveCustomFields(['mileage' => $mileage]);
        $job->syncTags($tags);
    }

    $names = [];
    $cursor = null;

    do {
        $page = ServiceJob::query()
            ->visibleTo($user, 'testing.deal.view')
            ->whereCustomField('mileage', FilterOperator::Between, ['10', '30'])
            ->whereCustomField('colours', FilterOperator::HasNoneOf, ['red'])
            ->whereCustomField('size', FilterOperator::NotEquals, 'large')
            ->whereTags(FilterOperator::HasAnyOf, [$vip->id])
            ->orderByCustomField('mileage', 'desc')
            ->cursorPaginate(1, cursor: $cursor);
        $names = [...$names, ...$page->pluck('name')->all()];
        $cursor = $page->nextCursor();
    } while ($cursor !== null && count($names) < 10);

    expect($names)->toBe($expected);
})->with([
    'own' => ['own', ['Own high', 'Own low']],
    'team' => ['team', ['Own high', 'Team', 'Own low']],
    'all' => ['all', ['Own high', 'Other team', 'Team', 'Own low']],
]);

it('refuses a filter it cannot apply', function (string $key, FilterOperator $operator, mixed $value, string $message) {
    expect(fn () => ServiceJob::query()->whereCustomField($key, $operator, $value)->get())
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'an unknown field' => ['vin', FilterOperator::Equals, 'x', '[testing.service_job] has no custom field [vin].'],
    'an operator of another type' => ['registration', FilterOperator::GreaterThan, 'x', 'does not support the [gt] operator'],
    'a text value that is not a string' => ['registration', FilterOperator::Equals, ['x'], 'must be a non-empty string'],
    'a float number' => ['mileage', FilterOperator::Equals, 1.5, 'must be an integer or a numeric string'],
    'an exponent number' => ['mileage', FilterOperator::Equals, '1e3', 'must be an integer or a numeric string'],
    'a number its column cannot hold' => ['mileage', FilterOperator::Equals, '1.2345678', 'at most 14 integer digits and 6 decimals'],
    'a single between bound' => ['mileage', FilterOperator::Between, ['1'], 'must be a [from, to] pair'],
    'a date that does not exist' => ['due_on', FilterOperator::On, '2026-02-30', 'must be a `Y-m-d` date'],
    'zero days' => ['due_on', FilterOperator::LastDays, 0, 'must be a whole number of days'],
    'an empty option list' => ['colours', FilterOperator::HasAnyOf, [], 'must be a list of 1 to'],
]);

it('refuses to filter or sort by an archived field', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->archived()->create(['key' => 'legacy']);
    app(CustomFields::class)->forget();

    expect(fn () => ServiceJob::query()->whereCustomField('legacy', FilterOperator::Empty))
        ->toThrow(InvalidArgumentException::class, 'Custom field [testing.service_job.legacy] is archived')
        ->and(fn () => ServiceJob::query()->orderByCustomField('legacy'))
        ->toThrow(InvalidArgumentException::class, 'Custom field [testing.service_job.legacy] is archived');
});

it('refuses to sort by a multi-select field or in an unknown direction', function () {
    expect(fn () => ServiceJob::query()->orderByCustomField('colours'))
        ->toThrow(InvalidArgumentException::class, 'is multi-select and cannot be sorted')
        ->and(fn () => ServiceJob::query()->orderByCustomField('mileage', 'sideways'))
        ->toThrow(InvalidArgumentException::class, 'Sort direction must be `asc` or `desc`');
});
