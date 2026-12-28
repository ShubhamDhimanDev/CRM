<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

test('a new password signs out the other browsers', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->get(route('profile.edit'))->assertOk();

    // Another browser changes the password.
    User::query()->findOrFail($user->id)->forceFill(['password' => Hash::make('another-password')])->save();
    Auth::forgetGuards();

    $this->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('the browser that changes the password stays signed in', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'another-password',
        'password_confirmation' => 'another-password',
    ])->assertSessionHasNoErrors();
    Auth::forgetGuards();

    $this->get(route('profile.edit'))->assertOk();
});
