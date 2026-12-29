<?php

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DateFormat;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\ImportRun;
use App\Modules\Reporting\Data\Report;
use App\Modules\Reporting\Data\ReportRow;
use App\Modules\Reporting\Enums\PeriodChoice;
use App\Modules\Reporting\Enums\ReportType;
use App\Modules\Reporting\Jobs\SendReportSummary;
use App\Modules\Reporting\Models\AdSpend;
use App\Modules\Reporting\Queries\Reports;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD', 'date_format' => DateFormat::DayMonthYear->value]);
    // 08:00 on Monday 1 March in Sydney, still February in UTC.
    $this->travelTo(CarbonImmutable::parse('2027-02-28T21:00:00Z'));
    $this->office = salesOffice();
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->website = LeadSource::factory()->create(['name' => 'Website']);
    $this->lead = fn (array $attribution = [], ?string $won = null): Deal => tap(
        Deal::factory()->for($this->pipeline)->ownedBy($this->office['agent'], $this->office['sales'])->withValue($won ?? '100')
            ->create(['created_at' => '2027-02-10 00:00:00', ...($won === null ? [] : ['status' => 'won', 'closed_at' => '2027-02-15 00:00:00'])]),
        fn (Deal $deal) => LeadAttribution::factory()->create(['deal_id' => $deal->id, 'source_id' => $this->website->id, 'channel' => 'paid_search', ...$attribution]),
    );
    $this->spend = fn (string $amount, string $first, string $last, ?string $campaign = 'Spring', string $channel = 'paid_search'): AdSpend => AdSpend::factory()
        ->over($first, $last)->create(['amount' => $amount, 'campaign' => $campaign, 'channel' => $channel]);
    $this->report = fn (string $viewer = 'admin', ReportType $type = ReportType::Sources): Report => app(Reports::class)
        ->make($type, $this->office[$viewer], PeriodChoice::LastMonth->period(app(Clock::class)));
    $this->ads = fn (array $rows): array => array_map(fn (ReportRow $row): array => [
        $row->name, $row->leads, $row->ads?->spend->toDecimalString(2), $row->ads?->costPerLead()?->toDecimalString(2), $row->ads?->returnOnSpend(),
    ], $rows);
    $this->form = fn (array $values = []): array => [
        'first_day' => '2027-02-01', 'last_day' => '2027-02-28', 'channel' => 'paid_search', 'campaign' => 'Spring', 'amount' => '250.50', 'note' => null, ...$values,
    ];
});

describe('in the reports', function () {
    test('spend stands next to the leads and wins of its channel and campaign', function () {
        ($this->lead)(['campaign_name' => 'Spring'], won: '600');
        ($this->lead)(['utm_campaign' => 'spring ']);
        ($this->lead)(['channel' => 'referral'], won: '1000');
        ($this->spend)('150', '2027-02-01', '2027-02-28', ' SPRING');
        ($this->spend)('50', '2027-02-01', '2027-02-28', null);
        ($this->spend)('80', '2027-02-10', '2027-02-10', 'Video', 'paid_social');

        $report = ($this->report)();

        expect(($this->ads)($report->tables[0]->rows))->toBe([['Website', 3, null, null, null]])
            ->and(($this->ads)($report->tables[1]->rows))->toBe([
                ['Referral', 1, null, null, null],
                ['Paid search', 2, '200.00', '100.00', 3.0],
                ['Paid social', 0, '80.00', null, 0.0],
            ])
            ->and(($this->ads)($report->tables[2]->rows))->toBe([
                ['Spring', 2, '150.00', '75.00', 4.0],
                ['Video', 0, '80.00', null, 0.0],
                ['No campaign', 1, '50.00', null, null],
            ])
            // Without the referral, which no ad paid for.
            ->and(($this->ads)([$report->total, $report->before]))->toBe([
                ['This period', 3, '280.00', '140.00', 2.14],
                ['Period before', 0, null, null, null],
            ]);
    });

    test('spend over more days than the period counts for the days in it', function () {
        ($this->spend)('310', '2027-01-01', '2027-01-31');
        ($this->spend)('300', '2027-01-30', '2027-02-02', 'Long weekend');
        ($this->spend)('365', '2027-01-01', '2027-12-31', null);
        ($this->spend)('10', '2027-03-01', '2027-03-01', 'March');

        $report = ($this->report)();

        expect($report->total->ads?->spend->storageValue())->toBe('178.0000')
            ->and($report->before->ads?->spend->storageValue())->toBe('491.0000');
    });

    test('only somebody who sees every deal and may see spend gets it', function (string $viewer, bool $sees) {
        ($this->lead)();
        ($this->spend)('100', '2027-02-01', '2027-02-28');
        grantPermissions($this->office['manager']->roles->first(), [AdSpend::VIEW_PERMISSION]);

        $report = ($this->report)($viewer);

        expect($report->hasAds())->toBe($sees)
            ->and($report->tables[2]->hasAds())->toBe($sees)
            ->and(count($report->tables[2]->rows))->toBe($sees ? 2 : 1);
    })->with([['admin', true], ['accounts', true], ['manager', false], ['agent', false]]);

    test('the sales report has none', function () {
        ($this->spend)('100', '2027-02-01', '2027-02-28');

        expect(($this->report)(type: ReportType::Sales)->hasAds())->toBeFalse();
    });

    test('the page, the files and the email have the figures', function () {
        ($this->lead)(['campaign_name' => 'Spring'], won: '630');
        ($this->spend)('150', '2027-02-01', '2027-02-28');
        $this->actingAs($this->office['admin']);

        $this->get(route('reporting.reports.show', ['sources', 'period' => 'last_month']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('total.ads', ['spend' => '150.0000', 'costPerLead' => '150.0000', 'returnOnSpend' => 4.2])
                ->where('before.ads', null)
                ->where('showsAdSpend', true));
        $csv = $this->post(route('reporting.reports.export', ['sources', 'csv', 'period' => 'last_month']))->assertOk()->getContent();
        expect($csv)->toContain('"Ad spend (AUD)","Cost per lead (AUD)","Return on ad spend (times)"')
            ->and(array_map(fn (array $row): array => [$row[1], ...array_slice($row, 8)], exportedRows($csv)))->toBe([
                ['2027-02-01 to 2027-02-28', '150.00', '150.00', '4.2'],
                ['2027-01-01 to 2027-01-31', '', '', ''],
                ['Website', '', '', ''],
                ['Paid search', '150.00', '150.00', '4.2'],
                ['Spring', '150.00', '150.00', '4.2'],
            ]);
        $this->post(route('reporting.reports.export', ['sources', 'pdf', 'period' => 'last_month']))->assertOk();

        SendReportSummary::dispatchSync($this->office['admin']->id, '2027-02-01', '2027-02-28');
        expect(app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getTextBody())
            ->toContain('Ad spend: $150.00 (the period before: -)')
            ->toContain('Return on ad spend: 4.2x (the period before: -)');
    });
});

describe('by hand', function () {
    test('spend is entered, changed and deleted, and audited', function () {
        $this->actingAs($this->office['accounts']);

        $this->post(route('reporting.ad-spend.store'), ($this->form)(['campaign' => ' Spring Sale ']))->assertSessionHasNoErrors();
        $spend = AdSpend::query()->sole();
        expect([$spend->campaign, $spend->campaign_key, $spend->amount->storageValue(), $spend->created_by])
            ->toBe(['Spring Sale', 'spring sale', '250.5000', $this->office['accounts']->id])
            ->and(app(MoneyValueRegistry::class)->anyStored())->toBeTrue();

        $this->put(route('reporting.ad-spend.update', $spend), ($this->form)(['amount' => '300', 'last_day' => '2027-02-14']))->assertSessionHasNoErrors();
        $this->get(route('reporting.ad-spend.show', $spend))->assertExactJson([
            'id' => $spend->id, 'first_day' => '2027-02-01', 'last_day' => '2027-02-14', 'channel' => 'paid_search', 'campaign' => 'Spring', 'amount' => '300.0000', 'note' => null,
        ]);

        $this->delete(route('reporting.ad-spend.destroy', $spend))->assertRedirect();
        expect(AdSpend::query()->count())->toBe(0)
            ->and(AuditLog::query()->where('event', 'like', 'reporting.ad_spend.%')->orderBy('id')->pluck('event')->all())
            ->toBe(['reporting.ad_spend.created', 'reporting.ad_spend.updated', 'reporting.ad_spend.deleted']);
    });

    test('what cannot be right is refused', function (array $values, string $field) {
        ($this->spend)('10', '2027-01-15', '2027-02-01');
        ($this->spend)('10', '2027-01-15', '2027-02-01', null);

        $this->actingAs($this->office['admin'])->post(route('reporting.ad-spend.store'), ($this->form)($values))->assertSessionHasErrors($field);

        expect(AdSpend::query()->count())->toBe(2);
    })->with([
        'days entered before' => [['campaign' => 'spring'], 'first_day'],
        'days entered before without a campaign' => [['campaign' => ''], 'first_day'],
        'the end before the start' => [['first_day' => '2027-02-10', 'last_day' => '2027-02-09'], 'last_day'],
        'more than a year' => [['campaign' => 'New', 'last_day' => '2028-02-02'], 'last_day'],
        'an unknown channel' => [['campaign' => 'New', 'channel' => 'billboard'], 'channel'],
        'an amount below zero' => [['campaign' => 'New', 'amount' => '-1'], 'amount'],
        'parts of a cent' => [['campaign' => 'New', 'amount' => '1.005'], 'amount'],
    ]);

    test('the same days can have spend on another campaign or channel', function () {
        ($this->spend)('10', '2027-02-01', '2027-02-28');
        $this->actingAs($this->office['admin']);

        foreach ([['campaign' => 'Summer'], ['campaign' => null], ['channel' => 'paid_social']] as $values) {
            $this->post(route('reporting.ad-spend.store'), ($this->form)($values))->assertSessionHasNoErrors();
        }

        expect(AdSpend::query()->count())->toBe(4);
    });

    test('who may see and enter it', function (string $viewer, int $see, int $enter) {
        $spend = ($this->spend)('10', '2027-01-01', '2027-01-31');
        $this->actingAs($this->office[$viewer]);

        $this->get(route('reporting.ad-spend.index'))->assertStatus($see);
        $this->get(route('reporting.ad-spend.show', $spend))->assertStatus($see);
        $this->post(route('reporting.ad-spend.export'))->assertStatus($see);
        $this->post(route('reporting.ad-spend.store'), ($this->form)())->assertStatus($enter);
        $this->put(route('reporting.ad-spend.update', $spend), ($this->form)(['campaign' => 'Other']))->assertStatus($enter);
        $this->delete(route('reporting.ad-spend.destroy', $spend))->assertStatus($enter);
    })->with([['admin', 200, 302], ['accounts', 200, 302], ['manager', 403, 403], ['agent', 403, 403], ['technician', 403, 403]]);

    test('somebody who may only look changes nothing', function () {
        $spend = ($this->spend)('10', '2027-01-01', '2027-01-31');
        $this->actingAs(userWithPermissions([AdSpend::VIEW_PERMISSION]));

        $this->get(route('reporting.ad-spend.index'))->assertInertia(fn (Assert $page) => $page
            ->where('canUpdate', false)->where('importer', null)->where('campaigns', [])->where('reports', [])->has('rows.data', 1));
        $this->delete(route('reporting.ad-spend.destroy', $spend))->assertForbidden();
        $this->post(route('platform.imports.store'), ['importer' => 'reporting.ad_spend', 'file' => UploadedFile::fake()->createWithContent('a.csv', "Day,Cost\n")])->assertForbidden();
    });

    test('the form offers the campaigns of recent leads once', function () {
        ($this->lead)(['campaign_name' => 'Spring', 'utm_campaign' => 'ignored']);
        ($this->lead)(['utm_campaign' => 'spring']);
        ($this->lead)(['utm_campaign' => 'Autumn']);

        $this->actingAs($this->office['admin'])->get(route('reporting.ad-spend.index'))
            ->assertInertia(fn (Assert $page) => $page->component('reporting/ad-spend')->where('campaigns', ['Autumn', 'spring'])->where('importer', 'reporting.ad_spend'));
    });
});

describe('from a file', function () {
    beforeEach(function () {
        Storage::fake(ImportRun::DISK);
        $this->actingAs($this->office['admin']);
        // Maps the columns as the import page suggests.
        $this->import = function (string $csv, string $channel = 'paid_search', bool $updates = true): array {
            $this->post(route('platform.imports.store'), ['importer' => 'reporting.ad_spend', 'file' => UploadedFile::fake()->createWithContent('spend.csv', $csv)])->assertSessionHasNoErrors();
            $run = ImportRun::query()->latest('id')->firstOrFail();
            $mapping = $this->get(route('platform.imports.show', $run))->inertiaProps('setup.preview.mapping');
            $this->put(route('platform.imports.start', $run), ['mapping' => $mapping, 'options' => ['channel' => $channel, 'update_existing' => $updates]])->assertSessionHasNoErrors();

            return array_map(fn (array $row): array => [$row[1], $row[2]], exportedRows($this->get($run->refresh()->reportUrl())->assertOk()->streamedContent()));
        };
        $this->stored = fn (): array => AdSpend::query()->orderBy('id')->get()
            ->map(fn (AdSpend $spend): array => [$spend->first_day, $spend->last_day, $spend->channel, $spend->campaign, $spend->amount->toDecimalString(2)])->all();
    });

    test('the report of an ad platform needs no mapping by hand', function (string $csv, string $channel, array $stored) {
        expect(($this->import)($csv, $channel))->toBe([['Created', '']])
            ->and(($this->stored)())->toBe([$stored]);
    })->with([
        'Google Ads' => ["Day,Campaign,Currency code,Clicks,Cost\n2027-02-03,Spring,AUD,12,\"1,250.40\"\n", 'paid_search', ['2027-02-03', '2027-02-03', 'paid_search', 'Spring', '1250.40']],
        'Meta' => ["Campaign name,Amount spent (AUD),Reporting starts,Reporting ends\nVideo,80,2027-02-01,2027-02-28\n", 'paid_social', ['2027-02-01', '2027-02-28', 'paid_social', 'Video', '80.00']],
        'an own list' => ["First day,Last day,Channel,Campaign,Amount\n01/02/2027,28/02/2027,paid SOCIAL,,\$80.00\n", 'paid_search', ['2027-02-01', '2027-02-28', 'paid_social', null, '80.00']],
    ]);

    test('importing again replaces amounts and counts nothing twice', function () {
        $first = "Day,Campaign,Cost\n2027-02-03,Spring,10\n2027-02-04,Spring,20\n";
        ($this->import)($first);

        expect(($this->import)(str_replace(',20', ',25', $first)))->toBe([['Updated', 'Nothing to change: this amount was already entered.'], ['Updated', '']])
            ->and(($this->import)($first, updates: false))->toBe([['Rejected', 'This spend is already entered.'], ['Rejected', 'This spend is already entered.']])
            ->and(array_column(($this->stored)(), 4))->toBe(['10.00', '25.00']);
    });

    test('a second row for the same campaign and day is reported, not taken for the total', function () {
        $file = "Day,Campaign,Cost\n2027-02-03,Spring,10\n2027-02-03,spring,20\n";

        foreach ([1, 2] as $time) {
            $report = ($this->import)($file);
            expect($report[1][0])->toBe('Rejected')
                ->and($report[1][1])->toContain('An earlier row of this file')
                ->and(array_column(($this->stored)(), 4))->toBe(['10.00']);
        }
    });

    test('a row that cannot be right is reported and the others are imported', function (string $row, string $reason) {
        ($this->spend)('5', '2027-02-01', '2027-02-07', 'Winter');

        $report = ($this->import)("Day,Channel,Campaign,Currency,Cost\n{$row}\n2027-02-03,,Spring,,10\n");

        expect($report)->toBe([['Rejected', $reason], ['Created', '']]);
    })->with([
        'no day' => [',,Spring,,10', 'The row has no day.'],
        'a total row' => ['Total,,,,10', '"Total" is not a date such as 2026-12-23.'],
        'unknown channel' => ['2027-02-04,Radio,Spring,,10', 'There is no channel "Radio".'],
        'other currency' => ['2027-02-04,,Spring,USD,10', 'The amount is in USD, but the CRM works in AUD.'],
        'no amount' => ['2027-02-04,,Spring,,', 'The amount field is required.'],
        'days entered before' => ['2027-02-04,,Winter,,10', 'Spend of this campaign is already entered for 2027-02-01 to 2027-02-07.'],
    ]);
});

test('Claude can enter ad spend and read it back', function () {
    useSigningKeys();
    $admin = $this->office['admin'];

    toolData(callTool($admin, 'change-admin', ['action' => 'reporting.ad-spend.store', 'fields' => ($this->form)()]));

    expect(AdSpend::query()->sole()->amount->toDecimalString(2))->toBe('250.50')
        ->and(json_encode(toolData(callTool($admin, 'read-admin', ['action' => 'reporting.ad-spend.index']))))->toContain('Spring');
});
