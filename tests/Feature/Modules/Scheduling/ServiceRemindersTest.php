<?php

use App\Modules\Activities\Models\Task;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Actions\ArchiveCompanyAsset;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Scheduling\Access\ServiceRemindersOfErasedContact;
use App\Modules\Scheduling\Access\ServiceRemindersOfMergedContact;
use App\Modules\Scheduling\Actions\CompleteJob;
use App\Modules\Scheduling\Data\Settings\ServiceRemindersSettings;
use App\Modules\Scheduling\Enums\ServiceReminderStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\ServiceReminder;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Melbourne', 'locale' => 'en_AU', 'currency' => 'AUD', 'business_days' => [1, 2, 3, 4, 5]]);
    storeSettings(ServiceRemindersSettings::class, ['enabled' => true, 'vehicle_field' => 'rego']);
    CustomField::factory()->create(['entity' => Deal::ALIAS, 'key' => 'rego', 'label' => 'Rego', 'type' => 'text']);

    // The rules and the text a new install of the pack gets.
    $pack = app_path('Modules/Platform/Packs/mobile-service');

    foreach (collect(require "{$pack}/booking_automation.php")->where('trigger', 'scheduling.services_due') as $rule) {
        AutomationRule::factory()->create([...$rule, 'steps' => array_map(fn (array $step): array => ['params' => [], ...$step], $rule['steps'])]);
    }

    MessageTemplate::factory()->create(collect(require "{$pack}/booking_templates.php")->firstWhere('key', 'service_reminder'));

    $this->office = salesOffice();
    $this->contact = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])
        ->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);

    $this->dealFor = function (?string $rego = null, array $assets = []): Deal {
        $deal = Deal::factory()->for($this->contact)->create();
        $rego === null || $deal->saveCustomFields(['rego' => $rego], $this->office['admin']);
        $deal->assets()->attach(array_map(fn (CompanyAsset $asset): int => $asset->id, $assets));

        return $deal;
    };
    $this->complete = function (Deal $deal): Booking {
        $booking = Booking::factory()->forDeal($deal)->create(['starts_at' => now()->subHour(), 'ends_at' => now()]);

        return app(CompleteJob::class)->handle(null, $booking, null);
    };
    // Every morning at ten in Melbourne, as the scheduler does.
    $this->morningOf = function (string $day): void {
        $this->travelTo(CarbonImmutable::parse("{$day} 09:59:00", 'Australia/Melbourne')->utc());
        $this->artisan('automation:sweep')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse("{$day} 10:00:30", 'Australia/Melbourne')->utc());
        $this->artisan('automation:sweep')->assertSuccessful();
    };
    $this->emails = fn () => CustomerMessage::query()->where('template_key', 'service_reminder')->get();

    // 15:00 in Melbourne.
    $this->travelTo(CarbonImmutable::parse('2027-02-01T04:00:00Z'));
});

test('a job plans the next service, which the customer is emailed about once and a colleague calls about', function () {
    ($this->complete)(($this->dealFor)('abc-123'));

    expect(ServiceReminder::query()->sole())
        ->due_on->toBe('2027-08-01')->serviced_on->toBe('2027-02-01')->vehicle_key->toBe('ABC123')->label->toBe('abc-123');

    ($this->morningOf)('2027-07-17');
    expect(($this->emails)())->toHaveCount(0);

    ($this->morningOf)('2027-07-18');
    ($this->morningOf)('2027-07-19');
    expect(($this->emails)())->toHaveCount(1)
        ->and(($this->emails)()->first())->body->toContain('abc-123')->is_marketing->toBeTrue()->context_id->toBe($this->contact->id)
        ->and(Task::query()->count())->toBe(0);

    // Seven days after is a Sunday, so the call is for Monday.
    ($this->morningOf)('2027-08-08');
    ($this->morningOf)('2027-08-09');
    $task = Task::query()->sole();
    expect($task)->owner_id->toBe($this->office['agent']->id)->contact_id->toBe($this->contact->id)->title->toContain('abc-123')
        ->and($task->due_at->setTimezone('Australia/Melbourne')->toDateString())->toBe('2027-08-09');
});

test('a later job of the same vehicle plans anew and leaves the other vehicle alone', function () {
    ($this->complete)(($this->dealFor)('ABC123'));
    ($this->complete)(($this->dealFor)('XYZ999'));
    $this->travelTo(CarbonImmutable::parse('2027-04-01T04:00:00Z'));
    ($this->complete)(($this->dealFor)('abc 123'));

    expect(ServiceReminder::query()->open()->orderBy('id')->pluck('due_on', 'vehicle_key')->all())
        ->toBe(['XYZ999' => '2027-08-01', 'ABC123' => '2027-10-01'])
        ->and(ServiceReminder::query()->where('status', ServiceReminderStatus::Done)->sole()->vehicle_key)->toBe('ABC123');
});

test('nothing is planned while it is switched off, but what was planned is done', function () {
    ($this->complete)(($this->dealFor)('ABC123'));
    app(UpdateSettings::class)->handle(null, ServiceRemindersSettings::class, ['enabled' => false]);
    ($this->complete)(($this->dealFor)('ABC123'));

    expect(ServiceReminder::query()->sole()->status)->toBe(ServiceReminderStatus::Done);
});

test('a customer with a job booked for the vehicle is left alone until it is cancelled', function () {
    ($this->complete)(($this->dealFor)('ABC123'));
    $booking = Booking::factory()->forDeal(($this->dealFor)('ABC123'))->create(['starts_at' => '2027-07-30 01:00:00']);
    ($this->morningOf)('2027-07-18');
    expect(($this->emails)())->toHaveCount(0);

    $booking->update(['status' => 'cancelled']);
    ($this->morningOf)('2027-07-19');
    expect(($this->emails)())->toHaveCount(1);
});

test('a job for another vehicle does not stop the reminder', function () {
    ($this->complete)(($this->dealFor)('ABC123'));
    Booking::factory()->forDeal(($this->dealFor)('XYZ999'))->create(['starts_at' => '2027-07-30 01:00:00']);

    ($this->morningOf)('2027-07-18');

    expect(($this->emails)())->toHaveCount(1);
});

test('who unsubscribed gets no email', function () {
    ($this->complete)(($this->dealFor)('ABC123'));
    app(OptOutOfMarketing::class)->byUser($this->office['admin'], $this->contact);

    ($this->morningOf)('2027-07-18');

    expect(($this->emails)())->toHaveCount(0);
});

test('a fleet gets one email that names its vehicles in use', function () {
    $company = Company::factory()->create();
    $this->contact->update(['company_id' => $company->id]);
    [$first, $second, $sold] = array_map(fn (string $identifier): CompanyAsset => CompanyAsset::factory()->for($company)->create(['identifier' => $identifier, 'name' => null]), ['FLT001', 'FLT002', 'FLT003']);

    ($this->complete)(($this->dealFor)(null, [$first, $sold]));
    $this->travelTo(CarbonImmutable::parse('2027-02-08T04:00:00Z'));
    // Only its registration was written on the deal.
    ($this->complete)(($this->dealFor)('flt-002'));
    app(ArchiveCompanyAsset::class)->handle($sold, true);

    ($this->morningOf)('2027-07-18');
    ($this->morningOf)('2027-07-25');

    expect(ServiceReminder::query()->pluck('company_asset_id')->sort()->values()->all())->toBe([$first->id, $second->id, $sold->id])
        ->and(($this->emails)())->toHaveCount(1)
        ->and(($this->emails)()->first()->body)->toContain('FLT001; FLT002')->not->toContain('FLT003');
});

test('a reminder is added by hand, moved and closed', function () {
    $this->actingAs($this->office['agent']);
    $this->post(route('scheduling.service-reminders.store', $this->contact), ['vehicle' => 'OLD 777, Mazda', 'due_on' => '2027-02-10'])->assertSessionHasNoErrors();
    $this->post(route('scheduling.service-reminders.store', $this->contact), ['vehicle' => 'old777, mazda', 'due_on' => '2027-02-10'])->assertSessionHasErrors('vehicle');
    $this->post(route('scheduling.service-reminders.store', $this->contact), ['vehicle' => 'NEW1', 'due_on' => '2027-02-01'])->assertSessionHasErrors('due_on');
    $this->post(route('scheduling.service-reminders.store', $this->contact), ['company_asset_id' => CompanyAsset::factory()->create()->id, 'due_on' => '2027-02-10'])->assertSessionHasErrors('company_asset_id');
    $reminder = ServiceReminder::query()->sole();

    // Less than 14 days ahead, so the next morning.
    ($this->morningOf)('2027-02-02');
    expect(($this->emails)())->toHaveCount(1);

    $this->put(route('scheduling.service-reminders.update', $reminder), ['due_on' => '2027-06-01'])->assertSessionHasNoErrors();
    expect($reminder->refresh())->due_on->toBe('2027-06-01')->reminded_at->toBeNull();

    $this->post(route('scheduling.service-reminders.dismiss', $reminder))->assertSessionHasNoErrors();
    $this->put(route('scheduling.service-reminders.update', $reminder), ['due_on' => '2027-07-01'])->assertSessionHasErrors('reminder');
    ($this->morningOf)('2027-05-20');
    expect(($this->emails)())->toHaveCount(1);
});

test('only who may change the contact sees the list and changes a reminder', function (string $user, int $page, int $change, int $rows) {
    $reminder = ServiceReminder::factory()->for($this->contact)->create(['due_on' => '2027-02-10']);
    ServiceReminder::factory()->create(['due_on' => '2027-02-10']);
    $this->actingAs($this->office[$user]);

    $response = $this->get(route('scheduling.service-reminders.index'))->assertStatus($page);
    $page !== 200 || $response->assertInertia(fn (Assert $page) => $page->has('reminders.data', $rows));
    $this->put(route('scheduling.service-reminders.update', $reminder), ['due_on' => '2027-03-01'])->assertStatus($change);
    $this->post(route('scheduling.service-reminders.store', $this->contact), ['vehicle' => 'NEW1', 'due_on' => '2027-03-01'])->assertStatus($change);
    $this->post(route('scheduling.service-reminders.dismiss', $reminder))->assertStatus($change);
})->with([
    'admin' => ['admin', 200, 302, 2],
    'its agent' => ['agent', 200, 302, 1],
    'a colleague' => ['colleague', 200, 403, 0],
    'a technician' => ['technician', 403, 403, 0],
]);

test('the pages of the contact and the company show what is due', function () {
    $company = Company::factory()->create();
    $this->contact->update(['company_id' => $company->id]);
    $asset = CompanyAsset::factory()->for($company)->create();
    ServiceReminder::factory()->for($this->contact)->create(['company_asset_id' => $asset->id, 'vehicle_key' => null, 'label' => null, 'due_on' => '2027-01-15']);
    $panel = fn ($panels) => collect($panels)->firstWhere('key', 'scheduling.service_reminders')['props'] ?? null;

    $this->actingAs($this->office['admin']);
    $this->get(route('contacts.show', $this->contact))->assertInertia(fn (Assert $page) => $page
        ->where('panels', fn ($panels): bool => $panel($panels)['reminders'][0]['isOverdue'] === true && $panel($panels)['choices'][0]['value'] === (string) $asset->id));
    $this->get(route('companies.show', $company))->assertInertia(fn (Assert $page) => $page
        ->where('panels', fn ($panels): bool => count($panel($panels)['reminders']) === 1 && $panel($panels)['canAdd'] === false));
});

test('reminders move with a merged contact and go with an erased one', function () {
    $survivor = Contact::factory()->create();
    ServiceReminder::factory()->for($this->contact)->create();

    app(ServiceRemindersOfMergedContact::class)->move($this->contact, $survivor, null);
    expect(ServiceReminder::query()->sole()->contact_id)->toBe($survivor->id);

    app(ServiceRemindersOfErasedContact::class)->erase($survivor);
    expect(ServiceReminder::query()->count())->toBe(0);
});

test('a long list of service reminders goes on on the next page', function () {
    ServiceReminder::factory()->count(51)->create(['contact_id' => $this->contact->id, 'due_on' => now()->addDays(5)->format('Y-m-d')]);

    $next = $this->actingAs($this->office['admin'])->get(route('scheduling.service-reminders.index'))->assertOk()->inertiaProps('reminders.next_page_url');

    $this->get($next)->assertInertia(fn (Assert $page) => $page->has('reminders.data', 1));
});
