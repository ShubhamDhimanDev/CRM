<?php

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

test('every server asks for a strong password', function (string $environment, bool $accepted) {
    Http::fake();
    app()->detectEnvironment(fn (): string => $environment);
    (new AppServiceProvider(app()))->boot();

    expect(Validator::make(['password' => 'simplepassword'], ['password' => Password::default()])->passes())->toBe($accepted);
})->with([
    ['production', false],
    ['staging', false],
    ['local', true],
]);
