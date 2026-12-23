<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The current remember token identifies the one permitted web session, even when
 * the browser did not request a persistent remember cookie.
 */
final class SingleSessionGuard extends SessionGuard
{
    private const SESSION_TOKEN = 'auth.single_session_token';

    private const INACTIVE = 'Your account is inactive. Contact HR to reactivate it.';

    public function login(Authenticatable $user, mixed $remember = false): void
    {
        if ($user instanceof User && ! $user->is_active) {
            throw ValidationException::withMessages(['email' => self::INACTIVE]);
        }
        $token = $this->rotateToken($user);
        if ($token === null) {
            throw new AuthenticationException;
        }

        $this->session->put(self::SESSION_TOKEN, $token);
        parent::login($user, $remember);
    }

    public function user(): ?Authenticatable
    {
        $user = parent::user();
        $inactive = $user instanceof User && ! $user->is_active;
        if ($user === null || (! $inactive && ! $this->session->has($this->getName()))) {
            return $user;
        }

        $stored = $this->session->get(self::SESSION_TOKEN);
        $current = $user->getRememberToken();
        if (! $inactive && is_string($stored) && is_string($current) && hash_equals($current, $stored)) {
            return $user;
        }

        $this->clearUserDataFromStorage();
        $this->session->invalidate();
        $this->session->regenerateToken();
        $this->session->flash('status', $inactive ? self::INACTIVE : __('Your session ended. Sign in again to continue.'));
        $this->user = null;
        $this->loggedOut = true;

        return null;
    }

    /** @param Recaller $recaller */
    protected function userFromRecaller(mixed $recaller): ?Authenticatable
    {
        $user = parent::userFromRecaller($recaller);
        if ($user === null) {
            return null;
        }

        $token = $this->rotateToken($user, $recaller->token());
        if ($token === null) {
            $this->viaRemember = false;

            return null;
        }

        $this->session->put(self::SESSION_TOKEN, $token);
        $this->queueRecallerCookie($user);

        return $user;
    }

    protected function cycleRememberToken(Authenticatable $user): void
    {
        $this->rotateToken($user, $user->getRememberToken());
    }

    private function rotateToken(Authenticatable $user, ?string $previousToken = null): ?string
    {
        if (! $user instanceof Model) {
            throw new LogicException('The single-session guard requires an Eloquent user.');
        }

        $column = $user->getRememberTokenName();
        $token = Str::random(60);
        $query = $user->newQuery()->whereKey($user->getKey())->where('is_active', true)->toBase();
        if ($previousToken !== null) {
            $query->where($column, $previousToken);
        }

        if ($query->update([$column => $token]) !== 1) {
            return null;
        }

        $user->setRememberToken($token);
        $user->syncOriginalAttribute($column);

        return $token;
    }
}
