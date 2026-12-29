<?php

namespace App\Models;

use App\Concerns\Models\HasAttendanceReview;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use Carbon\CarbonInterface;
use Database\Factories\CorrectionRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $employee_id
 * @property int|null $attendance_record_id
 * @property CorrectionType $type
 * @property string $reason
 * @property Carbon|null $proposed_time
 * @property Carbon|null $proposed_end_time
 * @property string|null $proposed_details
 * @property array<string, mixed>|null $original_values
 * @property RequestStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property int|null $endorsed_by
 * @property Carbon|null $endorsed_at
 * @property string|null $endorsement_notes
 * @property string|null $review_notes
 * @property string|null $rejection_reason
 * @property int|null $resulting_attendance_record_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee $employee
 * @property-read AttendanceRecord|null $attendanceRecord
 */
#[Fillable(['employee_id', 'attendance_record_id', 'type', 'reason', 'proposed_time', 'proposed_end_time', 'original_values'])]
class CorrectionRequest extends Model
{
    use HasAttendanceReview;

    /** @use HasFactory<CorrectionRequestFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CorrectionType::class,
            'status' => RequestStatus::class,
            'proposed_time' => 'datetime',
            'proposed_end_time' => 'datetime',
            'reviewed_at' => 'datetime',
            'endorsed_at' => 'datetime',
            'original_values' => 'array',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeForWorkDates(Builder $query, ?CarbonInterface $start, ?CarbonInterface $endExclusive): void
    {
        $workTime = DB::raw('COALESCE(result.effective_at, original.effective_at, correction_requests.proposed_time)');

        $query
            ->leftJoin('attendance_records as result', 'result.id', '=', 'correction_requests.resulting_attendance_record_id')
            ->leftJoin('attendance_records as original', 'original.id', '=', 'correction_requests.attendance_record_id');
        if ($start) {
            $query->where($workTime, '>=', $start);
        }
        if ($endExclusive) {
            $query->where($workTime, '<', $endExclusive);
        }
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<AttendanceRecord, $this>
     */
    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    /**
     * @return BelongsTo<AttendanceRecord, $this>
     */
    public function resultingAttendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'resulting_attendance_record_id');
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
