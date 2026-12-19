<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Database\Factories\AccessCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workplace_id
 * @property int|null $permanent_workplace_id
 * @property-read AccessCodeRequest|null $accessRequest
 * @property string $token
 * @property string $code
 * @property string|null $label
 * @property int|null $created_by
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property int $use_count
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Workplace $workplace
 */
#[Fillable(['workplace_id', 'permanent_workplace_id', 'token', 'code', 'label', 'created_by', 'expires_at', 'revoked_at', 'revoked_by'])]
#[Hidden(['token', 'code'])]
class AccessCode extends Model
{
    /** @use HasFactory<AccessCodeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
            'use_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Workplace, $this>
     */
    public function workplace(): BelongsTo
    {
        return $this->belongsTo(Workplace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<AccessCodeUse, $this>
     */
    public function uses(): HasMany
    {
        return $this->hasMany(AccessCodeUse::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at?->lessThanOrEqualTo(now()) ?? false;
    }

    /** @return HasOne<AccessCodeRequest, $this> */
    public function accessRequest(): HasOne
    {
        return $this->hasOne(AccessCodeRequest::class);
    }

    public function belongsToEmployee(Employee $employee): bool
    {
        return $this->permanent_workplace_id !== null || (
            $this->accessRequest?->status === RequestStatus::Approved
            && $this->accessRequest->employee_id === $employee->id
            && $this->accessRequest->user_id === $employee->user_id
            && $this->accessRequest->workplace_id === $this->workplace_id
            && $this->workplace_id === $employee->default_workplace_id
        );
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isActive(): bool
    {
        return ! $this->isExpired() && ! $this->isRevoked();
    }

    /**
     * The value encoded in the printed QR code: a link that opens the app's scan page.
     */
    public function qrPayload(): string
    {
        return rtrim(config()->string('app.url'), '/').route('attendance.scan', ['c' => $this->token], absolute: false);
    }
}
