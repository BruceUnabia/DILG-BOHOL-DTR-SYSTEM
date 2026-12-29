<?php

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['services.google_login' => [
        'client_id' => 'test-client',
        'client_secret' => 'test-secret',
        'redirect_uri' => route('google.callback'),
    ]]);
    Http::preventStrayRequests();
});

function startGoogleLogin(): string
{
    $response = test()->get(route('google.redirect'))->assertRedirect();
    $url = $response->headers->get('Location');
    parse_str(parse_url($url, PHP_URL_QUERY), $params);
    expect($url)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->and($params['scope'])->toBe('openid email')
        ->and($params['redirect_uri'])->toBe(route('google.callback'))
        ->and($params['code_challenge_method'])->toBe('S256');

    return route('google.callback', ['state' => $params['state'], 'code' => 'authorization-code']);
}

/** @param array<string, mixed> $claims */
function fakeGoogleIdentity(array $claims): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token']),
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
            'sub' => '1234', 'email_verified' => true, ...$claims,
        ]),
    ]);
}

test('Google login uses the existing verified account and preserves the intended destination', function () {
    $user = User::factory()->create(['email' => 'employee@gmail.com']);
    fakeGoogleIdentity(['email' => 'Employee@gmail.com']);
    $this->withSession(['url.intended' => route('profile.edit')]);
    $this->get(startGoogleLogin())->assertRedirect(route('profile.edit'))->assertSessionMissing('google_login');
    $this->assertAuthenticatedAs($user);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token'
        && $request['code'] === 'authorization-code' && filled($request['code_verifier']));
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer google-token'));
});

test('Workspace login preserves the Fortify two-factor challenge', function () {
    $user = User::factory()->withTwoFactor()->create(['email' => 'employee@office.test']);
    fakeGoogleIdentity(['email' => $user->email, 'hd' => 'office.test']);
    $this->get(startGoogleLogin())->assertRedirectToRoute('two-factor.login')->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertRedirect();
    $this->assertAuthenticatedAs($user);
});

test('Google sign-in requires one unambiguous account for the verified address', function () {
    User::factory()->create(['email' => 'employee@gmail.com']);
    User::factory()->create(['email' => 'Employee@gmail.com']);
    fakeGoogleIdentity(['email' => 'employee@gmail.com']);

    $this->get(startGoogleLogin())->assertRedirectToRoute('login')->assertSessionHasErrors('google');
    $this->assertGuest();
});

test('Google login rejects unauthorized accounts without provisioning users', function (string $reason) {
    $user = User::factory()->create([
        'email' => $reason === 'external' ? 'person@example.test' : 'employee@gmail.com',
        'is_active' => $reason !== 'inactive',
        'email_verified_at' => $reason === 'unverified account' ? null : now(),
    ]);
    fakeGoogleIdentity(['email' => $reason === 'unknown' ? 'other@gmail.com' : $user->email,
        'email_verified' => $reason !== 'unverified Google email']);
    $this->get(startGoogleLogin())->assertRedirectToRoute('login')->assertSessionHasErrors('google');
    $this->assertGuest();
    expect(User::count())->toBe(1);
})->with(['unknown', 'inactive', 'unverified account', 'unverified Google email', 'external']);

test('Google requires fresh single-use state before exchanging a code', function () {
    Http::fake();
    $url = startGoogleLogin();
    $this->get(route('google.callback', ['state' => 'wrong', 'code' => 'code']))->assertSessionHasErrors('google');
    $this->get($url)->assertSessionHasErrors('google');
    $url = startGoogleLogin();
    $this->travel(11)->minutes();
    $this->get($url)->assertSessionHasErrors('google');
    Http::assertNothingSent();
    $this->assertGuest();
});

test('provider failures return to password sign-in', function () {
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response([], 400)]);
    $this->get(startGoogleLogin())->assertRedirectToRoute('login')->assertSessionHasErrors('google');
    $this->assertGuest();
});

test('password sign-in remains available without a configured Google client and passkey endpoints are disabled', function () {
    config(['services.google_login.client_id' => null, 'inertia.ssr.enabled' => false]);
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('googleEnabled', false));
    $this->get(route('google.redirect'))->assertRedirectToRoute('login');
    foreach (['passkeys/login/options', 'user/passkeys/options', 'passkeys/confirm/options', '.well-known/passkey-endpoints'] as $path) {
        $this->get($path)->assertNotFound();
    }
});
