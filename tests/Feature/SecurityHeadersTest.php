<?php

use Illuminate\Support\Facades\Route;
use Inertia\DevTools\DevTools;

test('every answer carries the security headers', function (string $address) {
    $this->get($address)
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
})->with(['/login', '/dashboard', '/up', '/no-such-page']);

test('a stricter header of a route stays', function () {
    Route::get('/strict', fn () => response('ok')->withHeaders(['X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'no-referrer']));

    $this->get('/strict')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

test('the page recorder of Inertia stays off on a server that was left on APP_ENV=local', function () {
    $this->app['env'] = 'local';

    expect(DevTools::enabled())->toBeFalse();
});
