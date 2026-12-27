<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use Database\Factories\AccessCodeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property int|null $user_id
 * @property int $workplace_id
 * @property string $reason
 * @property RequestStatus $status
 * @property string|null $review_notes
 * @property Carbon $created_at
 * @property Carbon|null $reviewed_at
 * @property-read Employee $employee
 * @property-read Workplace $workplace
 * @property-read User|null $reviewer
 * @property-read AccessCode|null $accessCode
 */
#[Fillable(['employee_id', 'user_id', 'workplace_id', 'reason'])]
class AccessCodeRequest extends Model
{
    /** @use HasFactory<AccessCodeRequestFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => RequestStatus::class, 'reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Workplace, $this> */
    public function workplace(): BelongsTo
    {
        return $this->belongsTo(Workplace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<AccessCode, $this> */
    public function accessCode(): BelongsTo
    {
        return $this->belongsTo(AccessCode::class);
    }

    /** @param Builder<AccessCodeRequest> $query */
    public function scopeForReviewer(Builder $query, User $reviewer): void
    {
        if ($reviewer->isClusterHead()) {
            $query->where('workplace_id', $reviewer->workplace_id)
                ->whereRelation('employee', 'default_workplace_id', $reviewer->workplace_id)
                ->whereHas('employee.user', fn (Builder $user) => $user->whereIn('role', [UserRole::Employee, UserRole::FieldOfficer]));
        } elseif ($reviewer->isHumanResources()) {
            $query->whereDoesntHave('employee.user', fn (Builder $user) => $user->where('role', UserRole::FieldOfficer));
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    public function displayStatus(): string
    {
        return match (true) {
            $this->status !== RequestStatus::Approved => $this->status->value,
            $this->accessCode === null || $this->accessCode->isRevoked() => 'revoked',
            $this->accessCode->use_count > 0 => 'used',
            $this->accessCode->isExpired() => 'expired',
            default => 'approved',
        };
    }

    public function requesterAvatar(): ?string
    {
        $requester = $this->employee->user;

        return $requester !== null && $this->user_id === $requester->id ? $requester->avatarUrl() : null;
    }

    public static function latestFor(Employee $employee): ?self
    {
        return self::query()->where('employee_id', $employee->id)
            ->where('user_id', $employee->user_id)
            ->where('workplace_id', $employee->default_workplace_id)
            ->with('accessCode')->latest('id')->first();
    }
}
