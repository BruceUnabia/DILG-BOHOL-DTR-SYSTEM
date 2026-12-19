<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('the default local seed provides the five demo logins', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $this->withoutMiddleware(PreventRequestForgery::class);
    $this->seed(DatabaseSeeder::class);

    $logins = [
        'PDDemo' => 'pd',
        'HRDemo' => 'hr',
        'FODemo' => 'field_officer',
        'CHDemo' => 'cluster_head',
        'OPDDemo' => 'opd',
    ];
    expect(User::query()->where('is_active', true)->count())->toBe(count($logins));

    foreach ($logins as $login => $role) {
        $this->post(route('login.store'), ['email' => $login, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('name', $login)->sole();
        $this->assertAuthenticatedAs($user);
        expect($user->role->value)->toBe($role);
        $this->post(route('logout'))->assertRedirect(route('home'));
    }
});

test('reseeding replaces the old demo usernames and preserves their account records', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $this->withoutMiddleware(PreventRequestForgery::class);
    $fieldOfficer = User::factory()->create(['name' => 'FieldOfficerDemo', 'email' => 'field-officer@dilg-demo.test']);
    $clusterHead = User::factory()->create(['name' => 'ClusterHeadDemo', 'email' => 'cluster-head@dilg-demo.test']);
    $legacyAdmin = User::factory()->admin()->create(['name' => 'AdminDemo', 'email' => 'admin@dilg-demo.test']);
    $legacyEmployee = User::factory()->create(['name' => 'UserDemo', 'email' => 'employee@dilg-demo.test']);

    $this->seed(DatabaseSeeder::class);

    expect($fieldOfficer->refresh()->name)->toBe('FODemo');
    expect($clusterHead->refresh()->name)->toBe('CHDemo');
    expect($legacyAdmin->refresh()->is_active)->toBeFalse();
    expect($legacyEmployee->refresh()->is_active)->toBeFalse();

    foreach (['FieldOfficerDemo', 'ClusterHeadDemo', 'AdminDemo', 'UserDemo'] as $login) {
        $this->post(route('login.store'), ['email' => $login, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
});

test('demo aliases do not resolve outside the local environment', function () {
    User::factory()->create(['email' => 'pd@dilg-demo.test']);

    $this->post(route('login.store'), ['email' => 'PDDemo', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});
