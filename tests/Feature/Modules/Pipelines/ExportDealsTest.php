<?php

use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Actions\ExportList;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\ExportRun;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(ExportRun::DISK);
    storeSettings(RegionalSettings::class, ['currency' => 'AUD']);
    $this->office = salesOffice();
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
});

test('a text a spreadsheet would run as a formula is made harmless', function () {
    Deal::factory()->for($this->pipeline)->create(['title' => '=HYPERLINK("https://evil.example")']);

    $rows = exportedRows($this->actingAs($this->office['admin'])->post(route('deals.export'), ['columns' => ['title']])->streamedContent());

    expect($rows[0][0])->toBe('\'=HYPERLINK("https://evil.example")');
});

test('an export keeps the filters of the list', function () {
    Deal::factory()->for($this->pipeline)->create(['title' => 'Open one']);
    Deal::factory()->for($this->pipeline)->won()->create(['title' => 'Won one']);

    $csv = $this->actingAs($this->office['admin'])->post(route('deals.export'), ['filters' => [['filter' => 'status', 'operator' => 'is_any_of', 'value' => ['won']]]])->streamedContent();

    expect($csv)->toContain('Won one')->not->toContain('Open one');
});

test('a long export is written later, holds only what the user sees and is downloaded only by them', function () {
    $contact = Contact::factory()->create();
    $make = function (string $owner, string $team, int $count, string $title) use ($contact): void {
        $deal = Deal::factory()->for($this->pipeline)->for($contact)->ownedBy($this->office[$owner], $this->office[$team])->create(['title' => $title]);
        $row = Arr::except($deal->getAttributes(), ['id']);

        foreach (array_chunk(array_fill(0, $count - 1, $row), 100) as $rows) {
            DB::table('deals')->insert($rows);
        }
    };
    $make('agent', 'sales', ExportList::DIRECT_ROWS + 1, 'Ours');
    $make('outsider', 'service', 5, 'Theirs');

    $this->actingAs($this->office['manager'])->post(route('deals.export'))->assertRedirect();

    $run = ExportRun::query()->sole();
    $csv = $this->get($run->downloadPath())->assertOk()->streamedContent();
    expect($run->row_count)->toBe(ExportList::DIRECT_ROWS + 1)->and($csv)->toContain('Ours')->not->toContain('Theirs');

    $this->actingAs(staffMember(DefaultRole::Admin))->get($run->downloadPath())->assertNotFound();
    $this->travel(ExportRun::RETENTION_DAYS + 1)->days();
    $this->actingAs($this->office['manager'])->get($run->downloadPath())->assertForbidden();
});
