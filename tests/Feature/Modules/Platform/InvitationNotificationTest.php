<?php

use App\Modules\Platform\Notifications\InvitationNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('links to the acceptance page and escapes the names people typed', function () {
    $mail = (new InvitationNotification(
        token: 'the-token',
        brandName: 'Acme',
        inviterName: 'Eve [click](https://evil.example)',
        expiresAt: CarbonImmutable::parse('2026-12-25 10:00', 'UTC'),
    ))->toMail(new stdClass);

    expect($mail)
        ->subject->toBe('You are invited to Acme')
        ->actionUrl->toBe(route('platform.invitations.show', 'the-token'))
        ->and($mail->introLines[0])->toBe('Eve \[click\](https://evil.example) invited you to join Acme.')
        ->and($mail->outroLines[0])->toContain('2026-12-25 10:00');
});

it('never stores the plain token in the queue', function () {
    config(['queue.default' => 'database']);

    Notification::route('mail', 'sam@example.com')
        ->notify(new InvitationNotification('the-plain-token', 'Acme', 'Olive', CarbonImmutable::now()->addWeek()));

    $job = DB::table('jobs')->sole();

    expect($job->queue)->toBe('notifications')
        ->and($job->payload)->not->toContain('the-plain-token')
        ->and(app(Encrypter::class)->decrypt(json_decode($job->payload, true)['data']['command'], false))->toContain('the-plain-token');
});
