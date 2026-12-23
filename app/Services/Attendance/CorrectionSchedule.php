<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceType;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

final class CorrectionSchedule
{
    /** Call while holding the employee lock, both at submission and at final approval. */
    public static function validate(Employee $employee, CorrectionRequest $request): void
    {
        if ($request->type === CorrectionType::DuplicateAttendance) {
            return;
        }

        if ($request->type === CorrectionType::IncorrectAttendance
            && $request->attendanceRecord && $request->proposed_time?->equalTo($request->attendanceRecord->effective_at)) {
            throw ValidationException::withMessages(['proposed_time' => 'This entry already has the requested time.']);
        }

        [$start, $end, $arrivalId] = self::interval($request);
        if (! $start || ($end && (! $end->isSameDay($start) || $end->lte($start)))) {
            throw ValidationException::withMessages(['proposed_time' => 'Time-out must follow time-in on the same workday.']);
        }

        $arrivals = $employee->attendanceOn($start)->where('type', AttendanceType::TimeIn)
            ->with('timeOut')->get();
        foreach ($arrivals as $arrival) {
            if ($arrival->id === $arrivalId) {
                continue;
            }
            $departure = $arrival->timeOut;
            $until = $departure && ! $departure->isVoided() ? $departure->effective_at : null;
            if (self::overlaps($start, $end, $arrival->effective_at, $until)) {
                throw ValidationException::withMessages(['proposed_time' => 'This time overlaps an existing attendance entry. Check your history.']);
            }
        }

        if ($request->exists) {
            return;
        }

        $pending = $employee->correctionRequests()
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned])
            ->whereDate('proposed_time', $start)
            ->with(['attendanceRecord.timeOut', 'attendanceRecord.pairedTimeIn'])->get();
        foreach ($pending as $other) {
            if ($other->type === CorrectionType::DuplicateAttendance) {
                continue;
            }
            [$otherStart, $otherEnd] = self::interval($other);
            if ($otherStart && self::overlaps($start, $end, $otherStart, $otherEnd)) {
                throw ValidationException::withMessages(['proposed_time' => 'A correction for this period is already awaiting review.']);
            }
        }
    }

    /** @return array{0: CarbonInterface|null, 1: CarbonInterface|null, 2: int|null} */
    private static function interval(CorrectionRequest $request): array
    {
        if ($request->type === CorrectionType::MissingTimeIn) {
            return [$request->proposed_time, $request->proposed_end_time, null];
        }

        $record = $request->attendanceRecord;
        if ($request->type === CorrectionType::MissingTimeOut) {
            return [$record?->effective_at, $request->proposed_time, $record?->id];
        }
        if ($record?->type === AttendanceType::TimeOut) {
            return [$record->pairedTimeIn?->effective_at, $request->proposed_time, $record->paired_time_in_id];
        }

        return [$request->proposed_time, $record?->timeOut?->effective_at, $record?->id];
    }

    private static function overlaps(CarbonInterface $start, ?CarbonInterface $end, CarbonInterface $otherStart, ?CarbonInterface $otherEnd): bool
    {
        return ($end === null || $otherStart->lt($end)) && ($otherEnd === null || $start->lt($otherEnd));
    }
}
