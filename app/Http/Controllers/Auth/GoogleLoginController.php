<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Features;

class GoogleLoginController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        if (blank(config('services.google_login.client_id')) || blank(config('services.google_login.client_secret'))) {
            return $this->failed();
        }

        $state = Str::random(64);
        $verifier = Str::random(80);
        $request->session()->put('google_login', [
            'state' => $state,
            'verifier' => $verifier,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google_login.client_id'),
            'redirect_uri' => config('services.google_login.redirect_uri'),
            'response_type' => 'code',
            'scope' => 'openid email',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        $login = $request->session()->pull('google_login');
        $state = $request->query('state');
        $code = $request->query('code');
        if (! $login || $login['expires'] <= now()->timestamp || ! is_string($state)
            || ! hash_equals($login['state'], $state) || ! is_string($code) || blank($code) || $request->has('error')) {
            return $this->failed();
        }

        try {
            $token = Http::asForm()->acceptJson()->withoutRedirecting()->timeout(10)
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => config('services.google_login.client_id'),
                    'client_secret' => config('services.google_login.client_secret'),
                    'redirect_uri' => config('services.google_login.redirect_uri'),
                    'grant_type' => 'authorization_code',
                    'code_verifier' => $login['verifier'],
                    'code' => $code,
                ]);
            $accessToken = $token->json('access_token');
            if (! $token->ok() || ! is_string($accessToken) || blank($accessToken)) {
                return $this->failed();
            }

            $profile = Http::withToken($accessToken)->acceptJson()->withoutRedirecting()->timeout(10)
                ->get('https://openidconnect.googleapis.com/v1/userinfo');
        } catch (ConnectionException) {
            return $this->failed();
        }

        $email = $profile->json('email');
        if (! $profile->ok() || $profile->json('email_verified') !== true || ! is_string($email)
            || ! filter_var($email, FILTER_VALIDATE_EMAIL) || blank($profile->json('sub'))
            || (! str_ends_with(strtolower($email), '@gmail.com') && blank($profile->json('hd')))) {
            return $this->failed();
        }

        $matches = User::query()->whereRaw('lower(email) = ?', [strtolower($email)])->limit(2)->get();
        if ($matches->count() !== 1) {
            return $this->failed();
        }

        $user = $matches->sole();
        if (! $user->is_active || ! $user->hasVerifiedEmail()) {
            return $this->failed();
        }

        $request->session()->forget(['login.id', 'login.remember', 'auth.password_confirmed_at']);
        if (Features::enabled(Features::twoFactorAuthentication()) && $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->regenerate();
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);
            TwoFactorAuthenticationChallenged::dispatch($user);

            return to_route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function failed(): RedirectResponse
    {
        return to_route('login')->withErrors(['google' => __('Google sign-in could not be completed. Use the Google account registered with HR or sign in with your password.')]);
    }
}
