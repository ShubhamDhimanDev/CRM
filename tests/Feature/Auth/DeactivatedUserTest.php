<?php

use App\Models\User;
use App\Modules\Platform\Actions\DeactivateUser;
use App\Modules\Platform\Actions\ReactivateUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

test('deactivated users cannot log in with a correct password', function () {
    $user = User::factory()->deactivated()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors(['email' => 'Your account is deactivated.']);

    $this->assertGuest();
});

test('deactivated users with two-factor authentication do not reach the challenge', function () {
    $user = User::factory()->withTwoFactor()->deactivated()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors(['email' => 'Your account is deactivated.']);

    $this->assertGuest();
    expect(session()->has('login.id'))->toBeFalse();
});

test('a wrong password for a deactivated user gets the usual failure', function () {
    $user = User::factory()->deactivated()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors(['email' => __('auth.failed')]);
});

test('deactivated users cannot log in with a passkey', function () {
    $passkey = new Passkey;
    $passkey->setRelation('user', User::factory()->deactivated()->create());

    expect(Passkeys::allowsLogin(request(), $passkey))->toBeFalse();

    $passkey->setRelation('user', User::factory()->create());

    expect(Passkeys::allowsLogin(request(), $passkey))->toBeTrue();
});

test('an open session ends on the next request after deactivation', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->forceFill(['deactivated_at' => now()])->save();

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Your account is deactivated.']);

    $this->assertGuest();
});

/**
 * Signs the user in with "remember me", then forgets the session, as a
 * device does that comes back later with only its remember-me cookie.
 *
 * @return array{string, string} The cookie's name and value
 */
function rememberedDevice(User $user): array
{
    $name = Auth::guard('web')->getRecallerName();
    $response = test()->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => 'on',
    ])->assertSessionHasNoErrors();

    session()->flush();
    Auth::forgetGuards();

    return [$name, (string) $response->getCookie($name)?->getValue()];
}

test('a remember-me cookie signs an active user back in', function () {
    $user = User::factory()->create();

    $this->withCookie(...rememberedDevice($user))->get(route('dashboard'))->assertOk();

    $this->assertAuthenticatedAs($user);
});

test('a remember-me cookie does not sign a deactivated user in', function () {
    $user = User::factory()->create();
    $cookie = rememberedDevice($user);
    $user->refresh()->forceFill(['deactivated_at' => now()])->save();

    $this->withCookie(...$cookie)->get(route('dashboard'))->assertRedirect(route('login'));

    $this->assertGuest();
});

test('a remember-me cookie from before the deactivation stays dead after reactivation', function () {
    $user = User::factory()->create();
    $cookie = rememberedDevice($user);

    app(DeactivateUser::class)->handle(null, $user);
    app(ReactivateUser::class)->handle(null, $user);

    $this->withCookie(...$cookie)->get(route('dashboard'))->assertRedirect(route('login'));

    $this->assertGuest();
});

test('a user deactivated between the password and the two-factor challenge gets no page', function () {
    $user = User::factory()->withTwoFactor()->create();
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));
    $user->forceFill(['deactivated_at' => now()])->save();

    $this->post(route('two-factor.login.store'), ['recovery_code' => $user->recoveryCodes()[0]]);

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Your account is deactivated.']);
    $this->assertGuest();
});

test('resetting the password does not let a deactivated user in', function () {
    $user = User::factory()->deactivated()->create();

    $this->post(route('password.update'), [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'a-New-passw0rd!',
        'password_confirmation' => 'a-New-passw0rd!',
    ])->assertSessionHasNoErrors();
    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'a-New-passw0rd!',
    ])->assertSessionHasErrors(['email' => 'Your account is deactivated.']);
    $this->assertGuest();
});
