<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Features;
use Tests\TestCase;

/**
 * @param  array<string, mixed>  $data
 * @param  array<string, string>  $cookies
 * @param  array<string, string>  $headers
 */
function requestWithSessionCookies(TestCase $test, string $method, string $route, array $data = [], array $cookies = [], array $headers = []): TestResponse
{
    Auth::forgetGuards();
    Cookie::flushQueuedCookies();
    app('session.store')->flush();

    return $test->call($method, $route, $data, $cookies, server: $headers);
}

/** @return array<string, string> */
function sessionCookiesFrom(TestResponse $response): array
{
    return collect($response->headers->getCookies())
        ->mapWithKeys(fn ($cookie) => [$cookie->getName() => $cookie->getValue()])
        ->all();
}

test('a second sign-in replaces the first session for the same account', function (string $driver) {
    config(['session.driver' => $driver]);
    $user = User::factory()->create();
    $other = User::factory()->create();
    $credentials = ['email' => $user->email, 'password' => 'password'];
    $first = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), $credentials)->assertRedirect(route('dashboard', absolute: false)));
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $first)->assertOk();
    $otherSession = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), [
        'email' => $other->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false)));

    $second = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), $credentials)->assertRedirect(route('dashboard', absolute: false)));

    requestWithSessionCookies($this, 'PATCH', route('profile.update'), cookies: $first, headers: ['HTTP_ACCEPT' => 'application/json'])
        ->assertUnauthorized();
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $first)->assertRedirect(route('login'));
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $second)->assertOk();
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $otherSession)->assertOk();

    $fresh = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), $credentials, $first)
        ->assertRedirect(route('dashboard', absolute: false)));
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $fresh)->assertOk();
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $second)->assertRedirect(route('login'));
})->with(['array', 'database']);

test('remember me can restore only the latest login and replaces the previous session on restore', function () {
    $user = User::factory()->create();
    $credentials = ['email' => $user->email, 'password' => 'password', 'remember' => true];
    $recaller = Auth::guard('web')->getRecallerName();
    $first = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), $credentials)
        ->assertCookie($recaller));
    $second = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), $credentials)
        ->assertCookie($recaller));

    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: [$recaller => $first[$recaller]])
        ->assertRedirect(route('login'));
    $restored = sessionCookiesFrom(requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: [
        $recaller => $second[$recaller],
    ])->assertOk()->assertCookie($recaller));

    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $second)->assertRedirect(route('login'));
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: [$recaller => $second[$recaller]])
        ->assertRedirect(route('login'));
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $restored)->assertOk();
});

test('two-factor sign-in replaces a session only after the challenge succeeds', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    $user = User::factory()->create();
    $credentials = ['email' => $user->email, 'password' => 'password'];
    $first = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), $credentials)
        ->assertRedirect(route('dashboard', absolute: false)));
    $user->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $challenge = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), $credentials)
        ->assertRedirect(route('two-factor.login')));
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $first)->assertOk();

    $confirmed = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-1',
    ], $challenge)->assertRedirect(route('dashboard', absolute: false)));

    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $first)->assertRedirect(route('login'));
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $confirmed)->assertOk();
});

test('deactivation blocks login and invalidates existing and remembered sessions even after reactivation', function () {
    config(['session.driver' => 'array']);
    $user = User::factory()->create();
    $credentials = ['email' => $user->email, 'password' => 'password', 'remember' => true];
    $cookies = sessionCookiesFrom(requestWithSessionCookies($this, 'POST', route('login.store'), $credentials));
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $cookies)->assertOk();
    $user->refresh()->update(['is_active' => false]);
    expect($user->fresh()->remember_token)->toBeNull();
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $cookies)->assertRedirect(route('login'));
    requestWithSessionCookies($this, 'POST', route('login.store'), $credentials)->assertSessionHasErrors(['email' => 'Your account is inactive. Contact HR to reactivate it.']);
    $user->update(['is_active' => true]);
    requestWithSessionCookies($this, 'GET', route('dashboard'), cookies: $cookies)->assertRedirect(route('login'));
});
