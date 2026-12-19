<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\CorrectionType;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves or rejects an attendance correction.
 *
 * Original values are never overwritten: recorded_at (the official server timestamp) stays as
 * it was; adjustments go to effective_at; duplicates are voided rather than deleted; missing
 * entries are added as new records marked source = correction. Every change is audit-logged.
 */
class ReviewCorrectionRequest
{
    public function approve(CorrectionRequest $correction, User $reviewer, ?string $notes = null): CorrectionRequest
    {
        return DB::transaction(function () use ($correction, $reviewer, $notes) {
            $this->lockForReview($correction, $reviewer);

            if ($reviewer->endorsesAttendanceRequests()) {
                $previous = $correction->status;
                $correction->forceFill([
                    'status' => RequestStatus::Endorsed,
                    'endorsed_by' => $reviewer->id,
                    'endorsed_at' => now(),
                    'endorsement_notes' => $notes,
                ])->save();
                AuditLog::record('correction.endorsed', $correction, ['status' => $previous->value], ['status' => RequestStatus::Endorsed->value, 'notes' => $notes]);

                return $correction;
            }

            $resultingRecord = match ($correction->type) {
                CorrectionType::MissingTimeIn => $this->addMissingTimeIn($correction),
                CorrectionType::MissingTimeOut => $this->addMissingTimeOut($correction),
                CorrectionType::IncorrectAttendance => $this->adjustTime($correction),
                CorrectionType::DuplicateAttendance => $this->voidDuplicate($correction, $reviewer),
            };

            $correction->forceFill([
                'status' => RequestStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
                'resulting_attendance_record_id' => $resultingRecord->id,
            ])->save();

            AuditLog::record('correction.approved', $correction, null, [
                'type' => $correction->type->value,
                'attendance_record_id' => $resultingRecord->id,
                'notes' => $notes,
            ]);

            return $correction;
        });
    }

    public function reject(CorrectionRequest $correction, User $reviewer, ?string $notes = null): CorrectionRequest
    {
        return DB::transaction(function () use ($correction, $reviewer, $notes) {
            $this->lockForReview($correction, $reviewer);
            $correction->forceFill([
                'status' => RequestStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ])->save();

            AuditLog::record('correction.rejected', $correction, null, ['notes' => $notes]);

            return $correction;
        });
    }

    public function returnToOffice(CorrectionRequest $correction, User $reviewer, string $reason): CorrectionRequest
    {
        abort_unless($reviewer->isHumanResources(), 403);

        return DB::transaction(function () use ($correction, $reviewer, $reason) {
            $this->lockForReview($correction, $reviewer);
            if ($correction->status !== RequestStatus::Endorsed) {
                throw ValidationException::withMessages(['correction' => 'This request has no endorsement to return.']);
            }

            $correction->forceFill([
                'status' => RequestStatus::Returned,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => $reason,
            ])->save();
            AuditLog::record('correction.returned', $correction, [
                'status' => RequestStatus::Endorsed->value,
                'endorsed_by' => $correction->endorsed_by,
                'endorsement_notes' => $correction->endorsement_notes,
            ], ['status' => RequestStatus::Returned->value, 'notes' => $reason]);

            return $correction;
        });
    }

    private function addMissingTimeIn(CorrectionRequest $correction): AttendanceRecord
    {
        $proposedTimeIn = $this->requireTime($correction->proposed_time);
        $proposedTimeOut = $correction->proposed_end_time;
        if ($proposedTimeOut !== null && $correction->employee->attendanceRole() === UserRole::FieldOfficer) {
            $this->validateFieldOfficerPair($proposedTimeIn, $proposedTimeOut);
        }

        $timeIn = $this->createCorrectionRecord($correction, AttendanceType::TimeIn, $proposedTimeIn);

        if ($proposedTimeOut !== null) {
            $this->createCorrectionRecord($correction, AttendanceType::TimeOut, $proposedTimeOut, $timeIn);
        }

        return $timeIn;
    }

    private function addMissingTimeOut(CorrectionRequest $correction): AttendanceRecord
    {
        $timeIn = $this->requireRecord($correction);

        if ($timeIn->type !== AttendanceType::TimeIn || $timeIn->timeOut()->exists()) {
            throw ValidationException::withMessages(['correction' => 'That time-in already has a time-out.']);
        }

        $end = $this->requireTime($correction->proposed_time);
        if (! $end->isSameDay($timeIn->effective_at) || $end->lte($timeIn->effective_at)) {
            throw ValidationException::withMessages(['correction' => 'Time-out must follow time-in on the same workday.']);
        }

        return $this->createCorrectionRecord($correction, AttendanceType::TimeOut, $end, $timeIn);
    }

    private function adjustTime(CorrectionRequest $correction): AttendanceRecord
    {
        $record = $this->requireRecord($correction);
        $effectiveAt = $this->requireTime($correction->proposed_time);
        if ($correction->employee->attendanceRole() === UserRole::FieldOfficer) {
            $isTimeIn = $record->type === AttendanceType::TimeIn;
            $paired = $isTimeIn ? $record->timeOut : $record->pairedTimeIn;
            if ($paired !== null && ! $paired->isVoided()) {
                $this->validateFieldOfficerPair(
                    $isTimeIn ? $effectiveAt : $paired->effective_at,
                    $isTimeIn ? $paired->effective_at : $effectiveAt,
                );
            }

            if (! $effectiveAt->isSameDay($record->effective_at)) {
                $this->validateFieldOfficerSlot($correction->employee, $record->type, $effectiveAt);
            }
        }

        $before = $record->effective_at->toIso8601String();

        $record->forceFill(['effective_at' => $effectiveAt])->save();

        AuditLog::record('attendance.adjusted', $record, ['effective_at' => $before], [
            'effective_at' => $record->effective_at->toIso8601String(),
            'recorded_at_unchanged' => $record->recorded_at->toIso8601String(),
            'correction_request_id' => $correction->id,
        ]);

        return $record;
    }

    private function voidDuplicate(CorrectionRequest $correction, User $reviewer): AttendanceRecord
    {
        $record = $this->requireRecord($correction);

        // A time-in and its time-out are voided together, so a voided pair can never leave an
        // orphaned time-out or a half-closed time-in behind.
        $toVoid = $record->type === AttendanceType::TimeIn
            ? [$record, $record->timeOut]
            : [$record->pairedTimeIn, $record];

        $toVoid = array_filter($toVoid, fn (?AttendanceRecord $item) => $item !== null && ! $item->isVoided());

        foreach ($toVoid as $item) {
            $item->forceFill([
                'voided_at' => now(),
                'voided_by' => $reviewer->id,
                'void_reason' => 'Duplicate - correction request #'.$correction->id,
            ])->save();

            AuditLog::record('attendance.voided', $item, ['voided_at' => null], [
                'voided_at' => $item->voided_at?->toIso8601String(),
                'correction_request_id' => $correction->id,
            ]);
        }

        return $record;
    }

    private function createCorrectionRecord(
        CorrectionRequest $correction,
        AttendanceType $type,
        CarbonInterface $effectiveAt,
        ?AttendanceRecord $pairedTimeIn = null,
    ): AttendanceRecord {
        $employee = $correction->employee;
        if ($employee->attendanceRole() === UserRole::FieldOfficer) {
            $this->validateFieldOfficerSlot($employee, $type, $effectiveAt);
        }

        $workplaceId = $pairedTimeIn->workplace_id ?? $employee->default_workplace_id;

        if ($workplaceId === null) {
            throw ValidationException::withMessages(['correction' => 'The employee has no default workplace to attach the record to.']);
        }

        $record = AttendanceRecord::create([
            'employee_id' => $employee->id,
            'workplace_id' => $workplaceId,
            'type' => $type,
            'source' => AttendanceSource::Correction,
            'paired_time_in_id' => $pairedTimeIn?->id,
            'recorded_at' => now(),
            'effective_at' => $effectiveAt,
            'geofence_radius_meters' => 0,
            'geofence_status' => GeofenceStatus::Unverified,
            'location_source' => LocationSource::None,
            'location_error' => 'Added by approved correction request #'.$correction->id,
        ]);

        $record->forceFill(['transaction_number' => AttendanceRecord::formatTransactionNumber($record->id)])->save();

        AuditLog::record('attendance.created_by_correction', $record, null, [
            'type' => $type->value,
            'effective_at' => $record->effective_at->toIso8601String(),
            'correction_request_id' => $correction->id,
        ]);

        return $record;
    }

    private function validateFieldOfficerPair(CarbonInterface $arrival, CarbonInterface $departure): void
    {
        if (! $arrival->isSameDay($departure) || $departure->lt($arrival)) {
            throw ValidationException::withMessages([
                'correction' => 'Time-in and time-out must be in order on the same workday.',
            ]);
        }
    }

    private function validateFieldOfficerSlot(Employee $employee, AttendanceType $type, CarbonInterface $effectiveAt): void
    {
        if ($employee->attendanceOn($effectiveAt)->where('type', $type)->exists()) {
            throw ValidationException::withMessages([
                'correction' => $type === AttendanceType::TimeIn
                    ? 'This Field Officer already has a time-in on that workday.'
                    : 'This Field Officer already has a time-out on that workday.',
            ]);
        }
    }

    private function requireRecord(CorrectionRequest $correction): AttendanceRecord
    {
        $record = $correction->attendanceRecord;

        if ($record === null || $record->isVoided()) {
            throw ValidationException::withMessages(['correction' => 'The referenced attendance record no longer exists or is voided.']);
        }

        return $record;
    }

    private function requireTime(?CarbonInterface $time): CarbonInterface
    {
        if ($time === null) {
            throw ValidationException::withMessages(['correction' => 'This request has no proposed time.']);
        }

        return $time;
    }

    private function lockForReview(CorrectionRequest $correction, User $reviewer): void
    {
        $employee = Employee::query()->withinReviewAssignment($reviewer)->lockForUpdate()->findOrFail($correction->employee_id);
        $current = CorrectionRequest::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
        if ($reviewer->isOfficeAdmin() && $current->attendance_record_id !== null) {
            abort_unless($reviewer->canAccessWorkplace($current->attendanceRecord?->workplace_id), 404);
        }

        if (! $employee->requestAwaitsReview($reviewer, $current->status)) {
            throw ValidationException::withMessages(['correction' => 'This request is not awaiting your review.']);
        }

        $correction->setRawAttributes($current->getAttributes(), true);
    }
}
