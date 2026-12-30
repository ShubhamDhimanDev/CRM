<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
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

test('a page runs only the scripts of the CRM', function () {
    Vite::useHotFile(storage_path('framework/testing/no-hot-file'));

    $response = $this->get('/login')->assertOk();
    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect(preg_match("/script-src 'self' 'nonce-([^']+)';/", $policy, $match))->toBe(1)
        ->and($policy)->toContain("object-src 'none'")->toContain("base-uri 'self'")->toContain("frame-ancestors 'self'");

    preg_match_all('/<script(?![^>]*type="application\/json")[^>]*>/', (string) $response->getContent(), $scripts);

    expect($scripts[0])->not->toBeEmpty()->each->toContain("nonce=\"{$match[1]}\"");
});

test('the code that allows a script changes with every page', function () {
    Vite::useHotFile(storage_path('framework/testing/no-hot-file'));

    $first = $this->get('/login')->headers->get('Content-Security-Policy');

    expect($this->get('/login')->headers->get('Content-Security-Policy'))->not->toBe($first);
});

test('a stricter content policy of a route stays', function () {
    Route::get('/strict', fn () => response('ok')->withHeaders(['Content-Security-Policy' => "default-src 'none'"]));

    $this->get('/strict')->assertHeader('Content-Security-Policy', "default-src 'none'");
});

test('browsers stay on HTTPS once they opened the CRM over it', function () {
    $this->get('https://localhost/up')->assertHeader('Strict-Transport-Security', 'max-age=2592000');
    $this->get('http://localhost/up')->assertHeaderMissing('Strict-Transport-Security');
});
