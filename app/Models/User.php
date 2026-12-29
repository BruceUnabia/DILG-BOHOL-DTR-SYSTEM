<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property UserRole $role
 * @property bool $is_active
 * @property int|null $workplace_id
 * @property string|null $profile_picture_path
 * @property-read Workplace|null $workplace
 * @property-read Employee|null $employee
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'workplace_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'profile_picture_path'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * Mirror the column defaults so freshly created users are authorised correctly before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'employee',
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('is_active') && ! $user->is_active) {
                $user->setRememberToken(null);
            }
            if ($user->isDirty(['email', 'password', 'is_active'])) {
                // Recovery tokens are indexed by the address in use when issued.
                $previous = clone $user;
                $previous->email = $user->getOriginal('email');
                Password::deleteToken($previous);
            }
        });

        static::deleting(function (User $user): void {
            Password::deleteToken($user);
        });
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function avatarUrl(): ?string
    {
        return $this->profile_picture_path === null ? null : route('profile.picture.show', [
            'user' => $this,
            'v' => substr(hash('sha256', $this->profile_picture_path), 0, 16),
        ], absolute: false);
    }

    public function isAdmin(): bool
    {
        return ! $this->role->recordsAttendance();
    }

    /** @return BelongsTo<Workplace, $this> */
    public function workplace(): BelongsTo
    {
        return $this->belongsTo(Workplace::class);
    }

    public function isHumanResources(): bool
    {
        return $this->role === UserRole::HumanResources;
    }

    public function isOfficeAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isClusterHead(): bool
    {
        return $this->role === UserRole::ClusterHead;
    }

    public function isWorkplaceReviewer(): bool
    {
        return $this->isOfficeAdmin() || $this->isClusterHead();
    }

    public function requiresAttendanceLocation(): bool
    {
        return in_array($this->role, [UserRole::FieldOfficer, UserRole::ProgramCoordinator], true);
    }

    public function canAccessWorkplace(?int $workplaceId): bool
    {
        return ! $this->isWorkplaceReviewer() || ($workplaceId !== null && $this->workplace_id === $workplaceId);
    }
}
