<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Models\AccessCode;
use App\Models\AttendanceRecord;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Workplace;
use App\Services\Attendance\AttendanceTicket;
use App\Services\Geofence\GeofenceCalculator;
use App\Services\Geofence\LocationReading;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordAttendance
{
    public function __construct(private GeofenceCalculator $geofence) {}

    /**
     * Record a time-in or time-out using the server clock.
     *
     * The employee row is locked for the duration of the transaction, so two simultaneous
     * submissions (double tap, two tabs) are processed one after the other and the second
     * one sees the first one's result.
     *
     * @throws ValidationException when the employee's current state does not allow this action
     */
    public function handle(
        Employee $employee,
        AttendanceType $type,
        AttendanceTicket $ticket,
        LocationReading $reading,
        ?Device $device = null,
        ?string $ipAddress = null,
        ?string $verifiedFaceTemplate = null,
    ): AttendanceRecord {
        return DB::transaction(function () use ($employee, $type, $ticket, $reading, $device, $ipAddress, $verifiedFaceTemplate) {
            $lockedEmployee = Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if ($verifiedFaceTemplate !== null && $lockedEmployee->face_template !== $verifiedFaceTemplate) {
                throw ValidationException::withMessages(['face_capture' => 'Face enrollment changed. Please try again.']);
            }

            $accessCode = AccessCode::query()->findOrFail($ticket->accessCodeId);

            if (! $accessCode->isActive() || ! $accessCode->workplace->is_active) {
                throw ValidationException::withMessages([
                    'code' => 'This access code or workplace is no longer active. Please scan an active workplace QR code.',
                ]);
            }

            $serverTime = now();
            $openTimeIn = $lockedEmployee->openTimeIn();
            if ($openTimeIn !== null && $openTimeIn->effective_at->isBefore($serverTime->copy()->startOfDay())) {
                if ($type === AttendanceType::TimeOut) {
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
                        $openTimeIn->recorded_at->format('M j, g:i A'),
                        $openTimeIn->transaction_number,
                    ),
                ]);
            }

            if ($type === AttendanceType::TimeOut && $openTimeIn === null) {
                throw ValidationException::withMessages([
                    'type' => 'You have no active time-in to close. Time in first, or file a correction request.',
                ]);
            }

            $workplace = Workplace::query()->findOrFail($ticket->workplaceId);
            $geofence = $this->geofence->evaluate($workplace, $reading);

            $record = AttendanceRecord::create([
                'employee_id' => $lockedEmployee->id,
                'workplace_id' => $workplace->id,
                'access_code_id' => $accessCode->id,
                'device_id' => $device?->id,
                'type' => $type,
                'source' => AttendanceSource::Scan,
                'paired_time_in_id' => $type === AttendanceType::TimeOut ? $openTimeIn->id : null,
                'recorded_at' => $serverTime,
                'effective_at' => $serverTime,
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
                'face_verified_at' => $verifiedFaceTemplate === null ? null : $serverTime,
            ])->save();

            return $record;
        });
    }
}
