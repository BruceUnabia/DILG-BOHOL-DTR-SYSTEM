<?php

namespace App\Models;

use App\Enums\AttendanceType;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $employee_code
 * @property string $full_name
 * @property string|null $position
 * @property string|null $department
 * @property int|null $default_workplace_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Workplace|null $defaultWorkplace
 */
#[Fillable(['user_id', 'employee_code', 'full_name', 'position', 'department', 'default_workplace_id', 'is_active'])]
#[Hidden(['face_template'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'face_template' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Workplace, $this>
     */
    public function defaultWorkplace(): BelongsTo
    {
        return $this->belongsTo(Workplace::class, 'default_workplace_id');
    }

    /**
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function attendanceOn(CarbonInterface $date): HasMany
    {
        $start = $date->toImmutable()->startOfDay();

        return $this->attendanceRecords()->notVoided()
            ->where('effective_at', '>=', $start)
            ->where('effective_at', '<', $start->addDay());
    }

    /**
     * @return HasMany<AttendancePhoto, $this>
     */
    public function attendancePhotos(): HasMany
    {
        return $this->hasMany(AttendancePhoto::class);
    }

    /**
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * @return HasMany<OutsideWorkRecord, $this>
     */
    public function outsideWorkRecords(): HasMany
    {
        return $this->hasMany(OutsideWorkRecord::class);
    }

    /**
     * @return HasMany<CorrectionRequest, $this>
     */
    public function correctionRequests(): HasMany
    {
        return $this->hasMany(CorrectionRequest::class);
    }

    public function completedFieldOfficerDay(): bool
    {
        return $this->attendanceRole() === UserRole::FieldOfficer
            && $this->attendanceOn(today())->where('type', AttendanceType::TimeOut)->exists();
    }

    public function attendanceRole(): UserRole
    {
        return $this->user->role ?? UserRole::Employee;
    }

    /** @param Builder<Employee> $query */
    public function scopeWithinReviewAssignment(Builder $query, User $reviewer): void
    {
        if (! $reviewer->endorsesAttendanceRequests()) {
            return;
        }

        $query->whereNotNull('default_workplace_id')->where('default_workplace_id', $reviewer->workplace_id)
            ->where(fn (Builder $employees) => $reviewer->isClusterHead()
                ? $employees->whereRelation('user', 'role', UserRole::FieldOfficer)
                : $employees->where(fn (Builder $legacy) => $legacy->whereDoesntHave('user')
                    ->orWhereRelation('user', 'role', UserRole::Employee)));
    }

    public function requestAwaitsReview(User $reviewer, RequestStatus $status): bool
    {
        $endorserRole = $this->attendanceRole()->endorserRole();

        return match (true) {
            $reviewer->isHumanResources() => $status === ($endorserRole === null ? RequestStatus::Pending : RequestStatus::Endorsed),
            $reviewer->role === $endorserRole => in_array($status, [RequestStatus::Pending, RequestStatus::Returned], true),
            default => false,
        };
    }

    /**
     * The employee's time-in that has not yet been closed by a time-out, if any.
     */
    public function openTimeIn(): ?AttendanceRecord
    {
        return $this->attendanceRecords()
            ->notVoided()
            ->withoutTimeOut()
            ->latest('effective_at')
            ->latest('id')
            ->first();
    }
}
