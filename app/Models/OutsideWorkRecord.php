<?php

namespace App\Models;

use App\Concerns\Models\HasAttendanceReview;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use Database\Factories\OutsideWorkRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property string $activity_name
 * @property string $reason
 * @property Carbon $work_date
 * @property Carbon|null $work_end_date
 * @property OfficialBusinessPeriod|null $period
 * @property string|null $start_time
 * @property string|null $end_time
 * @property string $location
 * @property string|null $remarks
 * @property RequestStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property int|null $endorsed_by
 * @property Carbon|null $endorsed_at
 * @property string|null $endorsement_notes
 * @property string|null $review_notes
 * @property string|null $rejection_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee $employee
 */
#[Fillable(['employee_id', 'activity_name', 'reason', 'work_date', 'work_end_date', 'start_time', 'end_time', 'period', 'location', 'remarks'])]
class OutsideWorkRecord extends Model
{
    use HasAttendanceReview;

    /** @use HasFactory<OutsideWorkRecordFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'reason' => '',
        'location' => '',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'work_end_date' => 'date',
            'status' => RequestStatus::class,
            'period' => OfficialBusinessPeriod::class,
            'reviewed_at' => 'datetime',
            'endorsed_at' => 'datetime',
        ];
    }

    public const AWAITING = [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned];

    /** @return list<RequestStatus> */
    private static function reviewableStatuses(UserRole $role, UserRole $reviewer): array
    {
        if ($role !== UserRole::FieldOfficer) {
            return $role->reviewableStatusesFor($reviewer);
        }

        return match ($reviewer) {
            UserRole::ClusterHead => [RequestStatus::Pending, RequestStatus::Returned],
            UserRole::HumanResources => [RequestStatus::Endorsed],
            default => [],
        };
    }

    public function canBeReviewedBy(User $reviewer): bool
    {
        return $reviewer->canAccessWorkplace($this->employee->default_workplace_id)
            && in_array($this->status, self::reviewableStatuses($this->employee->attendanceRole(), $reviewer->role), true);
    }

    public function displayStatus(): string
    {
        return in_array($this->status, self::AWAITING, true) ? 'awaiting' : $this->status->value;
    }

    /** @return HasMany<OutsideWorkAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(OutsideWorkAttachment::class);
    }

    public function officialBusinessPeriod(): OfficialBusinessPeriod
    {
        return $this->period ?? match (true) {
            $this->start_time !== null && substr($this->start_time, 0, 5) >= '12:00' => OfficialBusinessPeriod::Afternoon,
            $this->end_time !== null && substr($this->end_time, 0, 5) <= '12:00' => OfficialBusinessPeriod::Morning,
            default => OfficialBusinessPeriod::WholeDay,
        };
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function endorser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'endorsed_by');
    }
}
