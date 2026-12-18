<?php

use App\Models\User;
use App\Modules\Notifications\Notifications\StaffNotification;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\EmailSettings;
use App\Modules\Platform\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * A staff notification with the given texts and link.
 */
function staffNotification(string $title = 'Entry posted', ?string $body = 'Invoice 1042 was posted.', ?string $url = '/testing/entries/42'): StaffNotification
{
    return new StaffNotification('ledger.entry_posted', [
        'title' => $title,
        'body' => $body,
        'url' => $url,
        'subject_type' => null,
        'subject_id' => null,
        'action_label' => 'View entry',
    ], ['database', 'mail']);
}

beforeEach(function () {
    Storage::fake('public');
});

it('renders the mail in the brand\'s name, logo, colours and sender name', function () {
    Setting::factory()->forGroup(BrandSettings::class, [
        'display_name' => 'Northwind Services',
        'logo_path' => 'brand/abc123.png',
        'primary_colour' => '#0B3D91',
        'accent_colour' => '#F5B700',
    ])->create();
    Setting::factory()->forGroup(EmailSettings::class, ['from_name' => 'Northwind Alerts', 'footer_text' => 'Northwind Services, 1 Harbour Road'])->create();

    $message = staffNotification()->toMail(User::factory()->create());
    $html = (string) $message->render();

    expect($message->from)->toBe([config('mail.from.address'), 'Northwind Alerts'])
        ->and($message->subject)->toBe('Entry posted')
        ->and($html)->toContain('alt="Northwind Services"')
        ->toContain('src="'.url(Storage::disk('public')->url('brand/abc123.png')).'"')
        ->toContain('data-brand="header" style="background-color: #0B3D91; color: #FFFFFF;')
        ->toContain('data-brand="button" style="border-radius: 6px; background-color: #F5B700;')
        ->toContain('color: #000000;">View entry</a>')
        ->toContain('href="'.url('/testing/entries/42').'"')
        ->toContain('Invoice 1042 was posted.')
        ->toContain('Northwind Services, 1 Harbour Road');
});

it('shows the brand name in place of a logo and sends from the brand name by default', function () {
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Northwind Services'])->create();

    $message = staffNotification()->toMail(User::factory()->create());
    $html = (string) $message->render();

    expect($message->from[1])->toBe('Northwind Services')
        ->and($html)->not->toContain('<img')
        ->toMatch('/data-brand="header"[^>]*>\s*Northwind Services\s*<\/td>/');
});

it('reads a brand change made after the notification was queued', function () {
    $brand = Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Old Name'])->create();
    $notification = staffNotification();

    $brand->update(['payload' => ['display_name' => 'New Name']]);
    app()->forgetScopedInstances();

    expect($notification->toMail(User::factory()->create())->from[1])->toBe('New Name');
});

it('escapes the texts', function () {
    $html = (string) staffNotification(title: '<script>alert(1)</script>', body: '<b>bold</b>')
        ->toMail(User::factory()->create())
        ->render();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<b>bold</b>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('leaves out the button when there is no link', function () {
    $html = (string) staffNotification(url: null)->toMail(User::factory()->create())->render();

    expect($html)->not->toContain('data-brand="button"');
});
