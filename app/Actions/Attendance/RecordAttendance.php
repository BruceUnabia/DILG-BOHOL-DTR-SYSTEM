<?php

namespace App\Actions\Attendance;

use App\Enums\AccessCodeUseResult;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AttendanceRecord;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Workplace;
use App\Services\Attendance\AttendanceTicket;
use App\Services\Geofence\GeofenceCalculator;
use App\Services\Geofence\LocationReading;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordAttendance
{
    public function __construct(private GeofenceCalculator $geofence) {}

    /**
     * Record the submission time and the effective time used in the DTR.
     *
     * The employee row is locked for the duration of the transaction, so two simultaneous
     * submissions (double tap, two tabs) are processed one after the other and the second
     * one sees the first one's result.
     *
     * @param  Closure(): ?Device  $resolveDevice
     *
     * @throws ValidationException when the employee's current state does not allow this action
     */
    public function handle(
        Employee $employee,
        AttendanceType $type,
        AttendanceTicket $ticket,
        LocationReading $reading,
        Closure $resolveDevice,
        ?string $ipAddress = null,
        ?string $attendanceTime = null,
    ): AttendanceRecord {
        return DB::transaction(function () use ($employee, $type, $ticket, $reading, $resolveDevice, $ipAddress, $attendanceTime) {
            $lockedEmployee = Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            $accessCode = AccessCode::query()->lockForUpdate()->findOrFail($ticket->accessCodeId);

            if (! $accessCode->isActive() || ! $accessCode->workplace->is_active
                || ! $accessCode->belongsToEmployee($lockedEmployee)) {
                throw ValidationException::withMessages([
                    'code' => 'This access code or workplace is no longer active. Please scan an active workplace QR code.',
                ]);
            }

            if ($accessCode->permanent_workplace_id === null
                && ($accessCode->use_count > 0 || AttendanceRecord::where('access_code_id', $accessCode->id)->exists())) {
                throw ValidationException::withMessages(['code' => AccessCodeUseResult::Used->message()]);
            }

            $serverTime = now();
            if ($ticket->expiresAt->lessThanOrEqualTo($serverTime)) {
                throw ValidationException::withMessages(['code' => 'Your scan expired. Scan again or enter your code.']);
            }

            if ($lockedEmployee->attendanceRecords()->where('id', '>', $ticket->lastRecordId)->exists()) {
                throw ValidationException::withMessages(['code' => 'Your attendance changed. Check your latest entry before scanning again or entering your code.']);
            }

            $isFieldOfficer = $lockedEmployee->attendanceRole() === UserRole::FieldOfficer;
            if ($attendanceTime !== null && ! $isFieldOfficer) {
                throw ValidationException::withMessages(['attendance_time' => 'Your time is set automatically.']);
            }

            $effectiveTime = $attendanceTime === null ? $serverTime : $serverTime->setTimeFromTimeString($attendanceTime);
            if ($effectiveTime->isAfter($serverTime)) {
                throw ValidationException::withMessages(['attendance_time' => 'Choose the current time or an earlier time today.']);
            }

            if ($isFieldOfficer) {
                $this->validateFieldOfficerPunch($lockedEmployee, $type, $effectiveTime);
            }

            $openTimeIn = $lockedEmployee->openTimeIn();
            if ($openTimeIn !== null && $openTimeIn->effective_at->isBefore($serverTime->copy()->startOfDay())) {
                if ($type === AttendanceType::TimeOut || ($lockedEmployee->attendanceRole()->requiresMissingTimeOutCorrection() && ! $openTimeIn->awaitingMissingTimeOut())) {
                    throw ValidationException::withMessages([
                        'type' => 'File a missing time-out correction for the previous workday.',
                    ]);
                }

                $openTimeIn = null;
            }

            if ($type === AttendanceType::TimeIn && $openTimeIn !== null) {
                throw ValidationException::withMessages([
                    'type' => sprintf(
                        'You are already timed in since %s (%s). Time out first.',
                        $openTimeIn->effective_at->format('M j, g:i A'),
                        $openTimeIn->transaction_number,
                    ),
                ]);
            }

            if ($type === AttendanceType::TimeOut && $openTimeIn === null) {
                throw ValidationException::withMessages([
                    'type' => 'You have no active time-in to close. Time in first, or file a correction request.',
                ]);
            }

            if ($openTimeIn !== null && $effectiveTime->isBefore($openTimeIn->effective_at)) {
                throw ValidationException::withMessages(['attendance_time' => 'Time-out cannot be earlier than your time-in.']);
            }

            if ($attendanceTime !== null && $type === AttendanceType::TimeIn && $lockedEmployee->attendanceRecords()
                ->notVoided()->where('type', AttendanceType::TimeOut)->where('effective_at', '>', $effectiveTime)->exists()) {
                throw ValidationException::withMessages(['attendance_time' => 'Time-in cannot be earlier than your last time-out.']);
            }

            $workplace = Workplace::query()->findOrFail($ticket->workplaceId);
            $geofence = $this->geofence->evaluate($workplace, $reading);

            $record = AttendanceRecord::create([
                'employee_id' => $lockedEmployee->id,
                'workplace_id' => $workplace->id,
                'access_code_id' => $accessCode->id,
                'device_id' => $resolveDevice()?->id,
                'type' => $type,
                'source' => AttendanceSource::Scan,
                'paired_time_in_id' => $type === AttendanceType::TimeOut ? $openTimeIn->id : null,
                'recorded_at' => $serverTime,
                'effective_at' => $effectiveTime,
                'latitude' => $reading->latitude,
                'longitude' => $reading->longitude,
                'gps_accuracy_meters' => $reading->accuracyMeters,
                'distance_meters' => $geofence->distanceMeters,
                'geofence_radius_meters' => $geofence->radiusMeters,
                'geofence_status' => $geofence->status,
                'location_source' => $reading->source,
                'location_error' => $reading->error,
                'ip_address' => $ipAddress,
            ]);

            $record->forceFill([
                'transaction_number' => AttendanceRecord::formatTransactionNumber($record->id),
            ])->save();

            if ($accessCode->permanent_workplace_id === null) {
                $accessCode->increment('use_count', 1, ['last_used_at' => now()]);
            }

            return $record;
        });
    }

    private function validateFieldOfficerPunch(Employee $employee, AttendanceType $type, CarbonInterface $effectiveTime): void
    {
        if ($employee->attendanceOn($effectiveTime)->where('type', $type)->exists()) {
            throw ValidationException::withMessages([
                'type' => $type === AttendanceType::TimeIn
                    ? 'Your time-in has already been recorded today.'
                    : 'Your time-out has already been recorded today.',
            ]);
        }

        if ($type === AttendanceType::TimeIn && $effectiveTime->hour >= 12) {
            throw ValidationException::withMessages(['attendance_time' => 'Enter a morning time-in before 12:00 PM.']);
        }

        if ($type === AttendanceType::TimeOut && $effectiveTime->hour < 12) {
            throw ValidationException::withMessages(['attendance_time' => 'Time-out is available from 12:00 PM.']);
        }
    }
}
