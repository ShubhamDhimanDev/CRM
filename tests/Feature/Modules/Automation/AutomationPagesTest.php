<?php

use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Automation\Queries\AutomationLog;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    $this->rule = AutomationRule::factory()->create([
        'key' => 'billing.overdue_reminders',
        'name' => 'Overdue invoice reminders',
        'trigger' => 'billing.invoice_issued',
        'conditions' => [['condition' => 'billing.invoice_is_unpaid', 'params' => []]],
        'steps' => [
            ['key' => 'mark', 'action' => 'billing.mark_overdue', 'params' => [], 'offset' => ['value' => 1, 'unit' => 'days', 'direction' => 'after', 'anchor' => 'invoice.due_on', 'at' => null, 'business_days' => false]],
            ['key' => 'remind', 'action' => 'communications.send_customer_message', 'params' => ['template' => 'invoice_overdue'], 'offset' => ['value' => 3, 'unit' => 'days', 'direction' => 'after', 'anchor' => 'invoice.due_on', 'at' => '09:00', 'business_days' => false], 'latest_only' => true],
        ],
    ]);
    $this->admin = MoneyFixtures::user(DefaultRole::Admin);
    $this->actingAs($this->admin);
    $this->steps = fn (array $offset = [], array $params = [], array $step = []): array => ['steps' => [
        ['key' => 'mark', 'offset' => ['value' => 1, 'unit' => 'days', 'at' => null, 'business_days' => false], 'params' => []],
        ['key' => 'remind', 'offset' => ['value' => 3, 'unit' => 'days', 'at' => '09:00', 'business_days' => false, ...$offset], 'params' => ['template' => 'invoice_overdue', ...$params], ...$step],
    ]];
});

it('opens the rules and the log to the roles that look after them', function (DefaultRole $role, bool $mayChange, bool $mayRead) {
    $this->actingAs(MoneyFixtures::user($role));

    $this->get(route('automation.rules.index'))->assertStatus($mayChange ? 200 : 403);
    $this->put(route('automation.rules.update', $this->rule), ($this->steps)(['value' => 5]))->assertStatus($mayChange ? 302 : 403);
    $this->put(route('automation.rules.active', $this->rule), ['active' => false])->assertStatus($mayChange ? 302 : 403);
    $this->get(route('automation.log.index'))->assertStatus($mayRead ? 200 : 403);

    expect($this->rule->refresh()->is_active)->toBe(! $mayChange)
        ->and($this->rule->steps[1]['offset']['value'])->toBe($mayChange ? 5 : 3);
})->with([
    'owner' => [DefaultRole::Owner, true, true],
    'admin' => [DefaultRole::Admin, true, true],
    'manager' => [DefaultRole::Manager, false, true],
    'accounts' => [DefaultRole::Accounts, false, false],
    'agent' => [DefaultRole::Agent, false, false],
    'technician' => [DefaultRole::FieldTechnician, false, false],
]);

it('shows a rule in words', function () {
    AutomationRule::factory()->archived()->create();
    ScheduledAction::factory()->count(2)->create(['rule_id' => $this->rule->id]);

    $this->get(route('automation.rules.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('automation/admin/rules')
        ->has('rules', 1)
        ->has('rules.0', fn (AssertableInertia $rule) => $rule
            ->where('name', 'Overdue invoice reminders')
            ->where('trigger', 'An invoice is issued')
            ->where('conditions', ['The invoice is still unpaid'])
            ->where('isComplete', true)
            ->where('switchedOffModules', [])
            ->where('waiting', 2)
            ->where('steps.0.label', 'Mark the invoice overdue')
            ->where('steps.0.offset.anchor', 'the due date')
            ->where('steps.1.fields.0.value', 'invoice_overdue')
            ->etc()));
});

it('says which module keeps a rule or a step from running', function () {
    $billing = AutomationRule::factory()->create(['name' => 'Zzz', 'trigger' => 'quotes.quote_sent', 'conditions' => [], 'steps' => [['key' => 'remind', 'action' => 'billing.mark_overdue', 'params' => []]]]);
    $unknown = AutomationRule::factory()->create(['name' => 'Aaa']);
    app(UpdateSettings::class)->handle(null, ModuleSettings::class, ['states' => ['billing' => false, 'payments' => false, 'accounting' => false]]);

    $rules = collect($this->get(route('automation.rules.index'))->inertiaProps('rules'))->keyBy('id');

    expect($rules[$this->rule->id]['switchedOffModules'])->toBe(['Billing'])
        ->and($rules[$billing->id]['switchedOffModules'])->toBe([])
        ->and($rules[$billing->id]['steps'][0]['switchedOffModule'])->toBe('Billing')
        ->and($rules[$unknown->id]['isComplete'])->toBeFalse();
});

it('changes when a step runs and nothing else about it', function () {
    $planned = ScheduledAction::factory()->create(['rule_id' => $this->rule->id]);
    $before = $planned->refresh()->due_at;

    $this->put(route('automation.rules.update', $this->rule), ($this->steps)(
        ['value' => 2, 'unit' => 'weeks', 'at' => '08:30', 'business_days' => true, 'direction' => 'before', 'anchor' => 'trigger'],
        ['made_up' => 'x'],
        ['action' => 'billing.alert_accounts_overdue', 'latest_only' => false],
    ))->assertRedirect(route('automation.rules.index'))->assertSessionHasNoErrors();

    expect($this->rule->refresh()->steps[1])->toEqual([
        'key' => 'remind',
        'action' => 'communications.send_customer_message',
        'params' => ['template' => 'invoice_overdue'],
        'offset' => ['value' => 2, 'unit' => 'weeks', 'direction' => 'after', 'anchor' => 'invoice.due_on', 'at' => '08:30', 'business_days' => false],
        'latest_only' => true,
    ])
        ->and($this->rule->updated_by)->toBe($this->admin->id)
        ->and($planned->refresh()->due_at->equalTo($before))->toBeTrue()
        ->and(AuditLog::query()->where('event', 'automation.rule.updated')->sole()->actor_id)->toBe($this->admin->id);
});

it('refuses a step that cannot be right', function (array $offset, array $params, string $error) {
    $this->put(route('automation.rules.update', $this->rule), ($this->steps)($offset, $params))->assertSessionHasErrors($error);

    expect($this->rule->refresh()->steps[1]['offset']['value'])->toBe(3);
})->with([
    'no value' => [['value' => ''], [], 'steps.1.offset.value'],
    'below zero' => [['value' => -1], [], 'steps.1.offset.value'],
    'part of a day' => [['value' => '1.5'], [], 'steps.1.offset.value'],
    'far too long' => [['value' => 100000], [], 'steps.1.offset.value'],
    'unknown unit' => [['unit' => 'fortnights'], [], 'steps.1.offset.unit'],
    'no time' => [['at' => '25:00'], [], 'steps.1.offset.at'],
    'unknown message' => [[], ['template' => 'nothing'], 'steps.1.params.template'],
    'message about another record' => [[], ['template' => 'quote_sent'], 'steps.1.params.template'],
]);

it('refuses steps that are not those of the rule', function (array $keys) {
    $this->put(route('automation.rules.update', $this->rule), ['steps' => array_map(fn (string $key): array => ['key' => $key, 'params' => []], $keys)])->assertSessionHasErrors('rule');
})->with([
    'one missing' => [['mark']],
    'other order' => [['remind', 'mark']],
    'one more' => [['mark', 'remind', 'mark']],
]);

it('cannot change a rule that was archived', function () {
    $this->rule->update(['archived_at' => now()]);

    $this->put(route('automation.rules.update', $this->rule), ($this->steps)())->assertNotFound();
    $this->put(route('automation.rules.active', $this->rule), ['active' => false])->assertNotFound();
});

it('cancels what waits for good when a rule is switched off', function () {
    $waiting = ScheduledAction::factory()->create(['rule_id' => $this->rule->id]);
    $other = ScheduledAction::factory()->create();

    $this->put(route('automation.rules.active', $this->rule), ['active' => false])->assertSessionHasNoErrors();
    $this->put(route('automation.rules.active', $this->rule), ['active' => true])->assertSessionHasNoErrors();

    expect($this->rule->refresh()->is_active)->toBeTrue()
        ->and($waiting->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and($other->refresh()->status)->toBe(ScheduledActionStatus::Pending);
});

describe('the log', function () {
    beforeEach(function () {
        $this->log = fn (array $query = []): array => $this->get(route('automation.log.index', $query))->assertOk()->inertiaProps('rows');
        $this->ran = fn (RunOutcome $outcome, ?string $message = null) => AutomationRun::factory()->create(['rule_id' => $this->rule->id, 'action' => 'billing.mark_overdue', 'outcome' => $outcome, 'message' => $message]);
    });

    it('filters by result and by rule', function (string $result, array $states) {
        foreach (RunOutcome::cases() as $outcome) {
            ($this->ran)($outcome);
        }
        AutomationRun::factory()->create();

        expect(array_column(($this->log)(['result' => $result, 'rule' => $this->rule->id])['data'], 'state'))->toBe($states);
    })->with([
        'done' => ['succeeded', ['succeeded']],
        'skipped' => ['skipped', ['skipped', 'skipped', 'skipped', 'skipped']],
        'failed' => ['failed', ['failed']],
    ]);

    it('says why a step did not run, and never shows the error itself', function (RunOutcome $outcome, ?string $message, ?string $explanation) {
        ($this->ran)($outcome, $message);

        expect(($this->log)()['data'][0]['explanation'])->toBe($explanation);
    })->with([
        'done' => [RunOutcome::Succeeded, null, null],
        'failed' => [RunOutcome::Failed, 'PDOException: password=secret', 'An error stopped it. The error log of the server says more.'],
        'condition' => [RunOutcome::SkippedCondition, 'Condition [billing.invoice_is_unpaid] failed.', 'This was no longer true: The invoice is still unpaid.'],
        'rule off' => [RunOutcome::SkippedRuleInactive, null, 'The rule was switched off.'],
        'module off' => [RunOutcome::SkippedModuleDisabled, null, 'A module it needs is switched off or no longer installed.'],
    ]);

    it('shows what waits, the next one first', function () {
        $later = ScheduledAction::factory()->create(['rule_id' => $this->rule->id, 'due_at' => now()->addDays(2)]);
        $next = ScheduledAction::factory()->create(['rule_id' => $this->rule->id, 'due_at' => now()->addDay(), 'attempts' => 1]);
        ScheduledAction::factory()->create(['rule_id' => $this->rule->id, 'status' => ScheduledActionStatus::Done]);

        $rows = ($this->log)(['show' => 'waiting'])['data'];

        expect(array_column($rows, 'id'))->toBe([$next->id, $later->id])
            ->and(array_column($rows, 'state'))->toBe(['retrying', 'waiting']);
    });

    it('names a record only to a user who may see it', function () {
        $manager = MoneyFixtures::user(DefaultRole::Manager);
        $invoices = MoneyFixtures::spread($manager, fn ($deal) => MoneyFixtures::issuedInvoice($deal));
        foreach ($invoices as $invoice) {
            AutomationRun::factory()->create(['rule_id' => $this->rule->id, 'subject_type' => $invoice->getMorphClass(), 'subject_id' => $invoice->id]);
        }

        $titles = array_column(array_column($this->actingAs($manager)->get(route('automation.log.index'))->inertiaProps('rows.data'), 'record'), 'title');

        expect($titles)->toBe([null, $invoices['team']->number, $invoices['own']->number]);
    });

    it('goes back page by page', function () {
        AutomationRun::factory()->count(AutomationLog::PER_PAGE + 1)->create(['rule_id' => $this->rule->id]);

        $first = ($this->log)();
        $second = $this->get($first['next_page_url'])->assertOk()->inertiaProps('rows');

        expect($first['data'])->toHaveCount(AutomationLog::PER_PAGE)
            ->and($first['prev_page_url'])->toBeNull()
            ->and($second['data'])->toHaveCount(1)
            ->and($second['next_page_url'])->toBeNull();
    });
});
