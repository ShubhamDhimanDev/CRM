<?php

use App\Models\User;
use App\Modules\Pipelines\Actions\ChangeDealOwner;
use App\Modules\Pipelines\Actions\MarkDealWon;
use App\Modules\Pipelines\Events\DealOwnerChanged;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Pipelines\Listeners\NotifyDealWon;
use App\Modules\Pipelines\Listeners\NotifyNewDealOwner;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->office = salesOffice();
    $this->owner = staffMember(DefaultRole::Owner);
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->dealOf = fn (?User $user, ?Team $team): Deal => Deal::factory()->for($this->pipeline)->ownedBy($user, $team)->create(['title' => 'Two tyres', 'value' => null]);
    $this->deal = ($this->dealOf)($this->office['agent'], $this->office['sales']);
    $this->ids = fn (string ...$names): array => collect($names)->map(fn (string $name): int => $this->office[$name]->id)->sort()->values()->all();
});

describe('a won deal', function () {
    beforeEach(function () {
        $this->win = fn (Deal $deal, ?User $winner): Deal => app(MarkDealWon::class)->handle($winner, $deal, '1250.50');
    });

    it('is told to the managers of its team and to accounts', function () {
        $this->actingAs($this->office['agent'])->post(route('deals.won', $this->deal), ['value' => '1250.50'])->assertSessionHasNoErrors();

        expect(alertedUsers(NotifyDealWon::TYPE))->toBe(($this->ids)('manager', 'accounts'))
            ->and(staffAlerts(NotifyDealWon::TYPE)->first()->data)
            ->title->toBe('Won: Two tyres')
            ->body->toBe("{$this->deal->contact->display_name}, \$1,250.50. Won by {$this->office['agent']->name}.")
            ->url->toBe("/deals/{$this->deal->id}");
    });

    it('is told to the managers of the teams above, not of those beside', function () {
        $company = Team::factory()->create();
        $this->office['sales']->update(['parent_id' => $company->id]);
        $director = staffMember(DefaultRole::Manager, $company);
        staffMember(DefaultRole::Manager, $this->office['service']);

        ($this->win)($this->deal, null);

        expect(alertedUsers(NotifyDealWon::TYPE))->toEqualCanonicalizing([...($this->ids)('manager', 'accounts'), $director->id]);
    });

    it('is not told to who won it', function () {
        ($this->win)($this->deal, $this->office['manager']);

        expect(alertedUsers(NotifyDealWon::TYPE))->toBe(($this->ids)('accounts'));
    });

    it('is told to the owners of the business when nobody else is there', function () {
        User::query()->whereKey(($this->ids)('manager', 'accounts'))->update(['deactivated_at' => now()]);

        ($this->win)($this->deal, $this->office['agent']);

        expect(alertedUsers(NotifyDealWon::TYPE))->toBe([$this->owner->id]);
    });

    it('is told once when the event arrives twice', function () {
        ($this->win)($this->deal, null);
        app(NotifyDealWon::class)->handle(new DealWon($this->deal->id, null));

        expect(alertedUsers(NotifyDealWon::TYPE))->toBe(($this->ids)('manager', 'accounts'));
    });

    it('is not told when it is no longer won, or gone', function () {
        app(NotifyDealWon::class)->handle(new DealWon($this->deal->id, null));
        app(NotifyDealWon::class)->handle(new DealWon($this->deal->id + 1000, null));

        expect(staffAlerts(NotifyDealWon::TYPE))->toBeEmpty();
    });
});

describe('a deal that changes hands', function () {
    beforeEach(function () {
        $this->give = fn (?User $giver, ?User $to, ?Team $team = null): Deal => app(ChangeDealOwner::class)->handle($giver, $this->deal, $to, $team);
    });

    it('is told to its new owner', function () {
        $this->actingAs($this->office['manager'])
            ->put(route('deals.owner', $this->deal), ['owner_id' => $this->office['colleague']->id, 'team_id' => $this->office['sales']->id])
            ->assertSessionHasNoErrors();

        expect(alertedUsers(NotifyNewDealOwner::TYPE))->toBe(($this->ids)('colleague'))
            ->and(staffAlerts(NotifyNewDealOwner::TYPE)->sole()->data)
            ->title->toBe('Now yours: Two tyres')
            ->body->toBe("{$this->office['manager']->name} gave it to you. Contact: {$this->deal->contact->display_name}.");
    });

    it('is told each time a user gets it', function () {
        ($this->give)($this->office['manager'], $this->office['colleague'], $this->office['sales']);
        ($this->give)($this->office['manager'], $this->office['agent'], $this->office['sales']);
        ($this->give)($this->office['manager'], $this->office['colleague'], $this->office['sales']);

        expect(alertedUsers(NotifyNewDealOwner::TYPE))->toEqualCanonicalizing([...($this->ids)('agent'), ...($this->ids)('colleague'), ...($this->ids)('colleague')]);
    });

    it('is not told when nobody else gave it to them', function (Closure $give) {
        $give->call($this);

        expect(staffAlerts(NotifyNewDealOwner::TYPE))->toBeEmpty();
    })->with([
        'taken' => [fn () => ($this->give)($this->office['colleague'], $this->office['colleague'], $this->office['sales'])],
        'given by the CRM' => [fn () => ($this->give)(null, $this->office['colleague'], $this->office['sales'])],
        'only another team' => [fn () => ($this->give)($this->office['manager'], $this->office['agent'], $this->office['service'])],
        'left to nobody' => [fn () => ($this->give)($this->office['manager'], null, $this->office['sales'])],
    ]);

    it('is not told to somebody who lost it again meanwhile', function () {
        app(NotifyNewDealOwner::class)->handle(new DealOwnerChanged($this->deal->id, null, $this->office['colleague']->id, $this->office['manager']->id));

        expect(staffAlerts(NotifyNewDealOwner::TYPE))->toBeEmpty();
    });
});
