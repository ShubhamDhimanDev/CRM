<?php

use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Actions\MarkDealLost;
use App\Modules\Pipelines\Actions\ReopenDeal;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use Carbon\CarbonImmutable;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD']);
    $pack = app_path('Modules/Platform/Packs/generic');
    $rule = collect(require "{$pack}/automation.php")->firstWhere('key', 'leads.win_back');
    AutomationRule::factory()->create([...$rule, 'conditions' => array_map(fn (array $condition): array => ['params' => [], ...$condition], $rule['conditions'])]);
    MessageTemplate::factory()->create(collect(require "{$pack}/templates.php")->firstWhere('key', 'win_back'));

    $this->owner = userWithRole(DefaultRole::Owner);
    $this->contact = Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->deal = Deal::factory()->for(Pipeline::factory()->withStages())->for($this->contact)->create(['title' => 'New tyres']);
    $this->lose = fn (string $reason = 'price_too_high') => app(MarkDealLost::class)->handle($this->owner, $this->deal, LostReason::factory()->create(['key' => $reason, 'requires_note' => false])->id);
    $this->sweepAt = function (string $utc): void {
        $this->travelTo(CarbonImmutable::parse($utc));
        $this->artisan('automation:sweep')->assertSuccessful();
    };
    $this->sent = fn (): int => CustomerMessage::query()->where('status', MessageStatus::Sent)->count();
    $this->travelTo(CarbonImmutable::parse('2027-02-01T04:00:00Z'));
});

test('a customer gets one email 30 days after the deal was lost', function () {
    ($this->lose)();

    ($this->sweepAt)('2027-03-02T22:59:00Z');
    expect(($this->sent)())->toBe(0);

    ($this->sweepAt)('2027-03-02T23:00:30Z');
    ($this->sweepAt)('2027-05-01T23:00:30Z');
    expect(($this->sent)())->toBe(1)
        ->and(CustomerMessage::query()->sole())->template_key->toBe('win_back')->body->toContain('New tyres');
});

test('nobody is won back who was no customer or came back already', function (string $reason, Closure $meanwhile) {
    ($this->lose)($reason);
    $this->travel(5)->days();
    $meanwhile->call($this);

    ($this->sweepAt)('2027-03-02T23:00:30Z');

    expect(($this->sent)())->toBe(0);
})->with([
    'spam' => ['spam', fn () => null],
    'out of the area' => ['out_of_area', fn () => null],
    'a newer deal' => ['price_too_high', fn () => Deal::factory()->for($this->contact)->create()],
    'opened again' => ['price_too_high', fn () => app(ReopenDeal::class)->handle($this->owner, $this->deal->refresh(), $this->deal->pipeline->stages()->where('type', 'open')->firstOrFail()->id)],
]);
