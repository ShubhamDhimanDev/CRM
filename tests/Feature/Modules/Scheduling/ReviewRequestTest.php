<?php

use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Scheduling\Actions\CompleteJob;
use App\Modules\Scheduling\Models\Booking;
use Carbon\CarbonImmutable;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD']);
    storeSettings(FollowUpSettings::class, ['review_url' => 'https://example.com/review', 'review_interval_days' => 180]);

    // The rule and text a new install of the pack gets.
    $pack = app_path('Modules/Platform/Packs/mobile-service');
    $rule = collect(require "{$pack}/booking_automation.php")->firstWhere('key', 'scheduling.review_request');
    AutomationRule::factory()->create([...$rule, 'conditions' => array_map(fn (array $condition): array => ['params' => [], ...$condition], $rule['conditions'])]);
    MessageTemplate::factory()->create(collect(require "{$pack}/booking_templates.php")->firstWhere('key', 'review_request'));

    $this->contact = Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->complete = function (): void {
        $booking = Booking::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now(), 'contact_id' => $this->contact->id, 'deal_id' => Deal::factory()->for($this->contact)]);
        app(CompleteJob::class)->handle(null, $booking, null);
    };
    $this->sweepAt = function (string $utc): void {
        $this->travelTo(CarbonImmutable::parse($utc));
        $this->artisan('automation:sweep')->assertSuccessful();
    };
    $this->sent = fn (): int => CustomerMessage::query()->where('template_key', 'review_request')->where('status', MessageStatus::Sent)->count();

    // 15:00 in Sydney.
    $this->travelTo(CarbonImmutable::parse('2027-02-01T04:00:00Z'));
});

test('a customer is asked for a review at ten the morning after the job', function () {
    ($this->complete)();

    ($this->sweepAt)('2027-02-01T22:59:00Z');
    expect(($this->sent)())->toBe(0);

    ($this->sweepAt)('2027-02-01T23:00:30Z');
    expect(CustomerMessage::query()->sole())->body->toContain('https://example.com/review')->is_marketing->toBeTrue()
        ->and(($this->sent)())->toBe(1);
});

test('the same customer is asked again only after the days that are set', function () {
    ($this->complete)();
    ($this->sweepAt)('2027-02-01T23:00:30Z');

    ($this->complete)();
    ($this->sweepAt)('2027-02-03T23:00:30Z');
    expect(($this->sent)())->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2027-08-10T04:00:00Z'));
    ($this->complete)();
    ($this->sweepAt)('2027-08-12T00:00:30Z');
    expect(($this->sent)())->toBe(2);
});

test('nobody is asked without a review link, nor who unsubscribed meanwhile', function (Closure $before, Closure $after) {
    $before->call($this);
    ($this->complete)();
    $after->call($this);

    ($this->sweepAt)('2027-02-01T23:00:30Z');

    expect(($this->sent)())->toBe(0);
})->with([
    'no link' => [fn () => app(UpdateSettings::class)->handle(null, FollowUpSettings::class, ['review_url' => null]), fn () => null],
    'unsubscribed' => [fn () => null, fn () => app(OptOutOfMarketing::class)->byUser(userWithRole(DefaultRole::Owner), $this->contact)],
]);
