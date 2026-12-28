<?php

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Platform\Fixtures\Packs\PackFixtures;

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
        ->expectsQuestion('Password for the demo staff logins (at least 12 characters, empty: nobody can sign in as them)', '')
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
