<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
});

test('changing the profile email retires recovery links for the old address', function () {
    $user = User::factory()->create();
    $previous = clone $user;
    $token = Password::createToken($user);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name, 'email' => 'new-address@example.test',
    ])->assertSessionHasNoErrors()->assertRedirectToRoute('profile.edit');

    expect(Password::tokenExists($previous, $token))->toBeFalse();
});

test('editing a display name keeps the current recovery link valid', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Updated Name', 'email' => $user->email,
    ])->assertSessionHasNoErrors()->assertRedirectToRoute('profile.edit');

    expect(Password::tokenExists($user, $token))->toBeTrue();
});

test('deleting an account retires its outstanding password reset link', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirectToRoute('home');

    expect(Password::tokenExists($user, $token))->toBeFalse();
});

test('account status changes retire recovery links issued before the change', function (bool $active) {
    $user = User::factory()->create(['is_active' => $active]);
    $token = Password::createToken($user);

    $user->update(['is_active' => ! $active]);

    expect(Password::tokenExists($user, $token))->toBeFalse();
})->with(['deactivation' => true, 'reactivation' => false]);

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response->assertOk();
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get(route('password.reset', $notification->token));

        $response->assertOk();

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});

test('password cannot be reset with invalid token', function () {
    $user = User::factory()->create();

    $response = $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertSessionHasErrors('email');
});
