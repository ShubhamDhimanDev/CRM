<?php

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Actions\CreateDeal;
use App\Modules\Pipelines\Data\DealData;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RemoveDemoDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Platform\Fixtures\Packs\PackFixtures;

const PASSWORD_QUESTION = 'Password for the demo staff logins (at least 12 characters, empty: nobody can sign in as them)';

beforeEach(function () {
    PackFixtures::environment();
    PackFixtures::releaseLock();
    Storage::fake('local');
});

function installForDemoData(): void
{
    test()->artisan('crm:install', [
        '--pack' => 'mobile-service', '--name' => 'Example', '--legal-name' => 'Example', '--locale' => 'en-AU',
        '--timezone' => 'Australia/Sydney', '--currency' => 'AUD', '--tax-label' => 'GST', '--tax-rate' => '10',
        '--prices-include-tax' => true, '--owner-name' => 'Olive Owner', '--owner-email' => 'owner@example.test',
        '--no-interaction' => true,
    ])->assertSuccessful();
}

test('demo data fills a fresh install and leaves nothing to be sent', function () {
    installForDemoData();
    config(['mail.default' => 'log', 'queue.default' => 'database']);

    $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
        ->expectsQuestion(PASSWORD_QUESTION, '')
        ->assertSuccessful();

    expect(Deal::query()->count())->toBe(60)
        ->and(Invoice::query()->whereNotNull('number')->whereNull('seller')->count())->toBe(0)
        ->and(CustomerMessage::query()->where('status', '!=', MessageStatus::Sent)->count())->toBe(0)
        ->and(CustomerMessage::query()->where('to_address', 'not like', '%@example.com')->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('scheduled_actions')->count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(config('mail.default'))->toBe('log')
        ->and(Mail::getDefaultDriver())->toBe('log')
        ->and(config('queue.default'))->toBe('database')
        ->and(now()->diffInMinutes(now('UTC'), true))->toBeLessThan(1);

    $staff = User::query()->where('email', 'demo.manager@example.com')->sole();
    expect(Hash::check('password', $staff->password))->toBeFalse();
});

test('demo data is refused in a database with contacts', function () {
    installForDemoData();
    Contact::factory()->create();

    expect(fn () => app(DemoDataSeeder::class)->run(app(Settings::class)))
        ->toThrow(RuntimeException::class, 'already has contacts')
        ->and(Deal::query()->count())->toBe(0);
});

/**
 * The number of rows in every table that holds records. Only the tables of this
 * database: in a parallel run the server also has those of the other processes.
 *
 * @return array<string, int>
 */
function rowCounts(): array
{
    $counts = [];

    foreach (array_diff(Schema::getTableListing(Schema::getCurrentSchemaListing(), schemaQualified: false), ['cache', 'cache_locks', 'jobs', 'sessions', 'sqlite_sequence']) as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    // MariaDB does not always list the tables in the same order.
    ksort($counts);

    return [...$counts, ...DB::table('number_sequences')->pluck('next_number', 'key')->all()];
}

function seedDemoData(): void
{
    test()->artisan('db:seed', ['--class' => DemoDataSeeder::class])->expectsQuestion(PASSWORD_QUESTION, '')->assertSuccessful();
}

test('removing the demo data leaves the install as it was', function () {
    installForDemoData();
    $before = rowCounts();
    seedDemoData();
    expect(Storage::disk('local')->allFiles('documents'))->not->toBeEmpty();

    $this->artisan('db:seed', ['--class' => RemoveDemoDataSeeder::class])->expectsConfirmation('Delete it?', 'no')->assertSuccessful();
    expect(Deal::query()->count())->toBe(60);

    $this->artisan('db:seed', ['--class' => RemoveDemoDataSeeder::class])->expectsConfirmation('Delete it?', 'yes')->assertSuccessful();
    expect(rowCounts())->toBe($before)
        ->and(Storage::disk('local')->allFiles('documents'))->toBeEmpty();
});

test('removing the demo data keeps the records of others and what they use', function () {
    installForDemoData();
    seedDemoData();
    $owner = User::query()->where('email', 'owner@example.test')->sole();
    $staff = User::query()->where('email', 'demo.agent@example.com')->sole();
    $real = Contact::factory()->create(['email' => 'real@example.com', 'email_normalized' => 'real@example.com', 'owner_id' => $staff->id]);
    $demoContact = Deal::query()->firstOrFail()->contact;
    $own = app(CreateDeal::class)->handle($owner, new DealData(contactId: $demoContact->id, title: 'My own deal'));

    $this->artisan('db:seed', ['--class' => RemoveDemoDataSeeder::class])
        ->expectsConfirmation('Delete it?', 'yes')
        ->expectsOutputToContain($demoContact->display_name)
        ->assertSuccessful();

    expect(Deal::query()->pluck('id')->all())->toBe([$own->id])
        ->and(Contact::query()->orderBy('id')->pluck('id')->all())->toBe([$demoContact->id, $real->id])
        ->and($staff->refresh()->deactivated_at)->not->toBeNull()
        ->and($real->refresh()->owner_id)->toBe($staff->id)
        ->and($owner->refresh()->deactivated_at)->toBeNull();
});

test('demo data of an earlier run is replaced', function () {
    installForDemoData();
    seedDemoData();

    $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
        ->expectsConfirmation('Delete it?', 'yes')
        ->expectsQuestion(PASSWORD_QUESTION, '')
        ->assertSuccessful();

    expect(Deal::query()->count())->toBe(60)->and(User::query()->count())->toBe(6);
});
