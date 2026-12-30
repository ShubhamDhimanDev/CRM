<?php

use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Actions\ApplyPack;
use App\Modules\Platform\Actions\NextNumber;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Actions\UpdateNumberSequence;
use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Data\SequencePattern;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\ResetPeriod;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\NumberSequence;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(fn () => $this->travelTo('2026-06-15 12:00:00'));

/**
 * The next number as the numbering page takes it from the form.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function numberingForm(array $values = []): array
{
    return ['pattern' => 'Q-{SEQ:5}', 'reset_period' => 'never', 'next_number' => null, ...$values];
}

it('saves the pattern, period and next number, and audits the change', function () {
    $admin = adminUser();

    $this->actingAs($admin)
        ->put(route('platform.numbering.update', Quote::NUMBER_SEQUENCE), numberingForm(['pattern' => 'QU/{YYYY}/{SEQ:3}', 'reset_period' => 'yearly', 'next_number' => 41]))
        ->assertRedirect(route('platform.numbering.index'))
        ->assertSessionHasNoErrors();

    expect(DB::transaction(fn (): string => app(NextNumber::class)->handle(Quote::NUMBER_SEQUENCE)))->toBe('QU/2026/041')
        ->and(AuditLog::query()->where('subject_type', NumberSequence::ALIAS)->sole())
        ->actor_id->toBe($admin->id)
        ->diff->toMatchArray(['after' => ['key' => Quote::NUMBER_SEQUENCE, 'next_number' => 41, 'reset_period' => 'yearly', 'current_period' => '2026', 'pattern' => 'QU/{YYYY}/{SEQ:3}', 'updated_by' => $admin->id]]);
});

it('refuses a pattern or number that would repeat or break numbers', function (array $form, string $field) {
    NumberSequence::factory()->create(['key' => Quote::NUMBER_SEQUENCE, 'pattern' => 'Q-{SEQ:5}', 'next_number' => 12]);

    $this->actingAs(adminUser())
        ->put(route('platform.numbering.update', Quote::NUMBER_SEQUENCE), numberingForm($form))
        ->assertSessionHasErrors($field);

    expect(NumberSequence::query()->sole())->pattern->toBe('Q-{SEQ:5}')->next_number->toBe(12);
})->with([
    'no number' => [['pattern' => 'Q-{YYYY}'], 'pattern'],
    'the number twice' => [['pattern' => '{SEQ}-{SEQ:3}'], 'pattern'],
    'other characters' => [['pattern' => 'Q #{SEQ}'], 'pattern'],
    'an unknown code' => [['pattern' => '{DD}-{SEQ}'], 'pattern'],
    'too long' => [['pattern' => str_repeat('Q', 31).'{SEQ}'], 'pattern'],
    'yearly without the year' => [['reset_period' => 'yearly'], 'pattern'],
    'monthly without the month' => [['pattern' => '{YYYY}-{SEQ}', 'reset_period' => 'monthly'], 'pattern'],
    'a lower next number' => [['next_number' => 11], 'next_number'],
    'a next number above the limit' => [['next_number' => UpdateNumberSequence::NEXT_NUMBER_MAX + 1], 'next_number'],
]);

it('writes no audit entry when nothing changed', function () {
    NumberSequence::factory()->create(['key' => Quote::NUMBER_SEQUENCE, 'pattern' => 'Q-{SEQ:5}', 'next_number' => 12]);

    $this->actingAs(adminUser())->put(route('platform.numbering.update', Quote::NUMBER_SEQUENCE), numberingForm(['next_number' => 12]))->assertSessionHasNoErrors();

    expect(AuditLog::query()->where('event', NumberSequence::ALIAS.'.updated')->count())->toBe(0);
});

it('goes on counting in the period in which the reset is switched on', function () {
    NumberSequence::factory()->create(['key' => Quote::NUMBER_SEQUENCE, 'pattern' => 'Q-{SEQ}', 'next_number' => 12]);
    app(UpdateNumberSequence::class)->handle(null, Quote::NUMBER_SEQUENCE, '{YY}-{SEQ}', ResetPeriod::Yearly);
    $take = fn (): string => DB::transaction(fn (): string => app(NextNumber::class)->handle(Quote::NUMBER_SEQUENCE));

    $thisYear = $take();
    $this->travelTo('2027-01-01 00:00:00');

    expect([$thisYear, $take()])->toBe(['26-12', '27-1']);
});

it('is for who may change the commerce settings', function (DefaultRole $role, int $status) {
    $user = MoneyFixtures::user($role);

    $this->actingAs($user)->get(route('platform.numbering.index'))->assertStatus($status);

    if ($status === 403) {
        $this->put(route('platform.numbering.update', Quote::NUMBER_SEQUENCE), numberingForm())->assertForbidden();
        expect(NumberSequence::query()->count())->toBe(0);
    }
})->with([
    'admin' => [DefaultRole::Admin, 200],
    'manager' => [DefaultRole::Manager, 403],
    'agent' => [DefaultRole::Agent, 403],
    'field technician' => [DefaultRole::FieldTechnician, 403],
]);

it('hides the numbering of a module that is switched off', function () {
    app(SetModuleEnabled::class)->handle(null, 'accounting', false);
    app(SetModuleEnabled::class)->handle(null, 'payments', false);
    app(SetModuleEnabled::class)->handle(null, 'billing', false);

    $this->actingAs(adminUser())->put(route('platform.numbering.update', Invoice::NUMBER_SEQUENCE), numberingForm())->assertNotFound();
});

it('takes the numbering of a pack once and keeps later changes', function () {
    $directory = sys_get_temp_dir().'/crm-pack-'.getmypid();
    File::ensureDirectoryExists("{$directory}/testing-numbers");
    File::put("{$directory}/testing-numbers/manifest.php", "<?php return ['key' => 'testing-numbers', 'label' => 'Numbers', 'description' => 'Numbers.', 'version' => '1.0.0', 'core_majors' => [1], 'sections' => ['sequences']];");
    File::put("{$directory}/testing-numbers/sequences.php", "<?php return [['key' => 'quotes.quote', 'pattern' => 'OFFER-{YYYY}-{SEQ:4}', 'reset_period' => 'yearly']];");
    $packs = new PackRegistry;
    $packs->addPath($directory);
    app()->instance(PackRegistry::class, $packs);

    app(ApplyPack::class)->handle('testing-numbers');
    $seeded = NumberSequence::query()->sole()->only(['key', 'pattern', 'reset_period']);
    app(UpdateNumberSequence::class)->handle(null, Quote::NUMBER_SEQUENCE, 'MINE-{SEQ}', ResetPeriod::Never);
    app(ApplyPack::class)->handle('testing-numbers');
    File::deleteDirectory($directory);

    expect($seeded)->toBe(['key' => Quote::NUMBER_SEQUENCE, 'pattern' => 'OFFER-{YYYY}-{SEQ:4}', 'reset_period' => ResetPeriod::Yearly])
        ->and(NumberSequence::query()->sole()->pattern)->toBe('MINE-{SEQ}');
});

it('fills in the codes of a pattern', function (string $pattern, int $number, string $expected) {
    expect(SequencePattern::of($pattern)->render($number, now()->toImmutable()))->toBe($expected);
})->with([
    'plain' => ['{SEQ}', 7, '7'],
    'padded' => ['INV-{SEQ:5}', 7, 'INV-00007'],
    'longer than its padding' => ['INV-{SEQ:2}', 1234, 'INV-1234'],
    'year and month' => ['{YYYY}/{MM}/{YY}.{SEQ}', 3, '2026/06/26.3'],
]);
