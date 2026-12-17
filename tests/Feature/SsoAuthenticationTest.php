<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
    config(['sso.required_identity_provider' => 'esh']);
});

test('a linked user is signed in through the identity provider', function () {
    $user = User::factory()->create();
    $user->forceFill(['sso_sub' => '1'])->save();

    Socialite::shouldReceive('driver->user')->andReturn(
        (new SocialiteUser)->map([
            'id' => '1',
            'name' => $user->name,
            'email' => $user->email,
            'nickname' => $user->email,
            'identity_provider' => 'esh',
        ])
    );

    $this->get(route('sso.callback'))
        ->assertRedirect(config('sso.after_login'));

    $this->assertAuthenticatedAs($user);

    expect($user->fresh()->sso_identity_provider)->toBe('esh');
});

test('an unknown identity provider user is provisioned locally', function () {
    Socialite::shouldReceive('driver->user')->andReturn(
        (new SocialiteUser)->map([
            'id' => '4242',
            'name' => 'SSO Person',
            'email' => 'sso.person@example.com',
            'nickname' => 'sso.person@example.com',
            'identity_provider' => 'esh',
        ])
    );

    $this->get(route('sso.callback'))
        ->assertRedirect(config('sso.after_login'));

    $user = User::query()->where('sso_sub', '4242')->first();

    expect($user)->not->toBeNull()
        ->and($user->email)->toBe('sso.person@example.com')
        ->and($user->username)->toBe('sso.person')
        ->and($user->sso_identity_provider)->toBe('esh');

    $this->assertAuthenticatedAs($user);
});

test('an account enrolled with another identity provider is refused', function () {
    Socialite::shouldReceive('driver->user')->andReturn(
        (new SocialiteUser)->map([
            'id' => '99',
            'name' => 'Wrong Provider',
            'email' => 'wrong.provider@example.com',
            'nickname' => 'wrong.provider@example.com',
            'identity_provider' => 'general',
        ])
    );

    $this->get(route('sso.callback'))
        ->assertForbidden()
        ->assertSee('Account not enrolled for this system — contact the Superadmin.');

    $this->assertGuest();

    expect(User::query()->where('sso_sub', '99')->exists())->toBeFalse();
});

test('an account without an identity provider is refused', function () {
    Socialite::shouldReceive('driver->user')->andReturn(
        (new SocialiteUser)->map([
            'id' => '100',
            'name' => 'Unassigned Person',
            'email' => 'unassigned@example.com',
            'nickname' => 'unassigned@example.com',
        ])
    );

    $this->get(route('sso.callback'))
        ->assertForbidden()
        ->assertSee('Account not enrolled for this system — contact the Superadmin.');

    $this->assertGuest();
});

test('an expired authorization request redirects back with an error', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);

    $this->get(route('sso.callback'))
        ->assertRedirect(route('sso.login'))
        ->assertSessionHasErrors('sso');
});
