<?php

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Reporting\Data\Report;
use App\Modules\Reporting\Data\ReportRow;
use App\Modules\Reporting\Enums\PeriodChoice;
use App\Modules\Reporting\Enums\ReportType;
use App\Modules\Reporting\Queries\DealBreakdown;
use App\Modules\Reporting\Queries\Reports;
use App\Modules\Reporting\Queries\SalesDashboard;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD']);
    // 08:00 on Monday 1 March in Sydney, still February in UTC.
    $this->travelTo(CarbonImmutable::parse('2027-02-28T21:00:00Z'));
    $this->office = salesOffice();
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->website = LeadSource::factory()->create(['name' => 'Website']);
    $this->deal = fn (array $values = [], array $attribution = [], string $owner = 'agent'): Deal => tap(
        Deal::factory()->for($this->pipeline)->ownedBy($this->office[$owner], $this->office[$owner === 'outsider' ? 'service' : 'sales'])->withValue('100.10')
            ->create(['created_at' => '2027-02-10 00:00:00', ...$values]),
        fn (Deal $deal) => LeadAttribution::factory()->create(['deal_id' => $deal->id, 'source_id' => $this->website->id, 'channel' => 'paid_search', ...$attribution]),
    );
    $this->report = fn (User $user, ReportType $type = ReportType::Sources, PeriodChoice $period = PeriodChoice::LastMonth): Report => app(Reports::class)
        ->make($type, $user, $period->period(app(Clock::class)));
    $this->rows = fn (array $rows): array => array_map(fn (ReportRow $row): array => [$row->name, $row->leads, $row->won, $row->lost, $row->value->toDecimalString(2)], $rows);
});

test('the source report counts leads when they came in and wins when they were closed', function () {
    $phone = LeadSource::factory()->manual()->create(['name' => 'Phone']);
    ($this->deal)();
    ($this->deal)(['status' => 'won', 'closed_at' => '2027-02-15 00:00:00'], ['campaign_name' => 'Spring']);
    ($this->deal)(['status' => 'lost', 'closed_at' => '2027-02-15 00:00:00'], ['utm_campaign' => 'Spring']);
    ($this->deal)(['created_at' => '2027-01-10 00:00:00', 'status' => 'won', 'closed_at' => '2027-02-15 00:00:00'], ['source_id' => $phone->id, 'channel' => 'gone']);
    ($this->deal)(['created_at' => '2027-01-10 00:00:00', 'status' => 'won', 'closed_at' => '2027-01-15 00:00:00']);
    Deal::factory()->for($this->pipeline)->create(['created_at' => '2027-02-10 00:00:00']);
    ($this->deal)()->delete();

    $report = ($this->report)($this->office['admin']);

    expect(($this->rows)([$report->total, $report->before]))->toBe([['This period', 4, 2, 1, '200.20'], ['Period before', 2, 1, 0, '100.10']])
        ->and(($this->rows)($report->tables[0]->rows))->toBe([['Website', 3, 1, 1, '100.10'], ['Phone', 0, 1, 0, '100.10'], ['Not recorded', 1, 0, 0, '0.00']])
        ->and(($this->rows)($report->tables[1]->rows))->toBe([['Paid search', 3, 1, 1, '100.10'], ['gone', 0, 1, 0, '100.10'], ['Not recorded', 1, 0, 0, '0.00']])
        ->and(($this->rows)($report->tables[2]->rows))->toBe([['Spring', 2, 1, 1, '100.10'], ['No campaign', 2, 1, 0, '100.10']]);
});

test('a report has only the deals its reader sees', function (string $viewer, array $names) {
    foreach (['agent', 'colleague', 'outsider'] as $owner) {
        $this->office[$owner]->forceFill(['name' => $owner])->save();
        ($this->deal)(owner: $owner);
    }

    $report = ($this->report)($this->office[$viewer], ReportType::Sales);

    expect($report->total->leads)->toBe(count($names))
        ->and(array_column($report->tables[0]->rows, 'name'))->toBe($names);
})->with([
    ['admin', ['agent', 'colleague', 'outsider']],
    ['manager', ['agent', 'colleague']],
    ['agent', ['agent']],
]);

test('days are those of the install, and the figures agree with the dashboard', function () {
    ($this->deal)(['created_at' => '2027-02-28 12:59:59']);
    ($this->deal)(['created_at' => '2027-02-28 13:00:00', 'first_contacted_at' => '2027-02-28 13:10:00']);
    ($this->deal)(['status' => 'won', 'closed_at' => '2027-02-28 12:59:59']);
    ($this->deal)(['status' => 'won', 'closed_at' => '2027-02-28 13:00:00']);
    $agent = $this->office['agent'];

    $month = ($this->report)($agent, period: PeriodChoice::ThisMonth)->total;
    $recent = ($this->report)($agent, period: PeriodChoice::LastThirtyDays)->total;
    $dashboard = app(SalesDashboard::class)->handle($agent);

    expect($month->leads)->toBe(1)->toBe($dashboard['newToday']['count'])
        ->and($month->won)->toBe(1)->toBe($dashboard['won']['count'])
        ->and($month->value->storageValue())->toBe($dashboard['won']['value'])
        ->and($recent->responseSeconds())->toBe(600)->toBe($dashboard['response']['averageSeconds'])
        ->and($recent->winRate())->toBe($dashboard['conversion']['rate']);
});

test('each period and the one before it', function (PeriodChoice $choice, array $days, array $before) {
    $clock = app(Clock::class);
    $period = $choice->period($clock, '2027-02-10', '2027-02-12');

    expect([$period->firstDay, $period->lastDay])->toBe($days)
        ->and([$period->before($clock)->firstDay, $period->before($clock)->lastDay])->toBe($before);
})->with([
    [PeriodChoice::LastWeek, ['2027-02-22', '2027-02-28'], ['2027-02-15', '2027-02-21']],
    [PeriodChoice::LastThirtyDays, ['2027-01-31', '2027-03-01'], ['2027-01-01', '2027-01-30']],
    [PeriodChoice::ThisMonth, ['2027-03-01', '2027-03-01'], ['2027-02-28', '2027-02-28']],
    [PeriodChoice::LastMonth, ['2027-02-01', '2027-02-28'], ['2027-01-01', '2027-01-31']],
    [PeriodChoice::ThisYear, ['2027-01-01', '2027-03-01'], ['2026-11-02', '2026-12-31']],
    [PeriodChoice::LastYear, ['2026-01-01', '2026-12-31'], ['2025-01-01', '2025-12-31']],
    [PeriodChoice::Custom, ['2027-02-10', '2027-02-12'], ['2027-02-07', '2027-02-09']],
]);

test('campaigns past the limit share a row, so the totals still add up', function () {
    foreach (range(1, DealBreakdown::ROWS_MAX + 2) as $number) {
        ($this->deal)(attribution: ['utm_campaign' => "Campaign {$number}"]);
    }

    $rows = ($this->report)($this->office['admin'])->tables[2]->rows;

    expect($rows)->toHaveCount(DealBreakdown::ROWS_MAX + 1)
        ->and(end($rows)->name)->toBe('2 others')
        ->and(array_sum(array_column($rows, 'leads')))->toBe(DealBreakdown::ROWS_MAX + 2);
});

test('who may open and export the reports', function (string $viewer, int $open, int $export) {
    $this->actingAs($this->office[$viewer]);

    $this->get(route('reporting.reports.show'))->assertStatus($open);
    $this->post(route('reporting.reports.export', ['sources', 'csv']))->assertStatus($export);
})->with([['admin', 200, 200], ['manager', 200, 200], ['agent', 200, 403], ['accounts', 200, 200], ['technician', 403, 403]]);

test('the page shows the report of the address', function () {
    ($this->deal)(['status' => 'won', 'closed_at' => '2027-02-15 00:00:00']);
    $this->actingAs($this->office['admin']);

    $this->get(route('reporting.reports.show', ['sources', 'period' => 'custom', 'from' => '2027-02-01', 'to' => '2027-02-28']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('reporting/report')
            ->where('report.type', 'sources')
            ->where('period.choice', 'custom')
            ->where('total', ['name' => 'This period', 'leads' => 1, 'responseSeconds' => null, 'won' => 1, 'lost' => 0, 'winRate' => 1, 'value' => '100.1000', 'ads' => null])
            ->has('tables', 3)
            ->where('canExport', true));
    $this->get(route('reporting.reports.show', ['period' => 'custom', 'from' => '2027-02-02', 'to' => '2027-02-01']))->assertSessionHasErrors('to');
    $this->get(route('reporting.reports.show', ['period' => 'custom']))->assertSessionHasErrors(['from', 'to']);
    $this->get(route('reporting.reports.show', ['period' => 'whenever']))->assertSessionHasErrors('period');
    $this->get('/reports/unknown')->assertNotFound();
});

test('the CSV file has every part of the report and runs no formulas', function () {
    ($this->deal)(['first_contacted_at' => '2027-02-10 00:10:00', 'status' => 'won', 'closed_at' => '2027-02-15 00:00:00'], ['utm_campaign' => '=1+1']);

    $response = $this->actingAs($this->office['admin'])
        ->post(route('reporting.reports.export', ['sources', 'csv', 'period' => 'last_month']))
        ->assertOk()->assertDownload('sources-report-2027-02-01-to-2027-02-28.csv');

    expect(exportedRows($response->getContent()))->toBe([
        ['This period', '2027-02-01 to 2027-02-28', '1', '10', '1', '0', '100', '100.10'],
        ['Period before', '2027-01-01 to 2027-01-31', '0', '', '0', '0', '', '0.00'],
        ['By source', 'Website', '1', '10', '1', '0', '100', '100.10'],
        ['By channel', 'Paid search', '1', '10', '1', '0', '100', '100.10'],
        ['By campaign', "'=1+1", '1', '10', '1', '0', '100', '100.10'],
    ])->and(AuditLog::query()->where('event', 'reporting.report.exported')->sole()->context)
        ->toMatchArray(['report' => 'sources', 'format' => 'csv', 'from' => '2027-02-01', 'to' => '2027-02-28']);
});

test('the PDF file is a PDF', function () {
    ($this->deal)();

    $response = $this->actingAs($this->office['admin'])
        ->post(route('reporting.reports.export', ['sales', 'pdf', 'period' => 'last_month']))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF-')
        ->and($response->headers->get('Content-Disposition'))->toContain('sales-report-2027-02-01-to-2027-02-28.pdf');
});
