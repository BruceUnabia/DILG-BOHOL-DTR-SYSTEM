<?php

namespace Database\Factories;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Workplace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $recordedAt = now();

        return [
            'employee_id' => Employee::factory(),
            'workplace_id' => Workplace::factory(),
            'type' => AttendanceType::TimeIn,
            'source' => AttendanceSource::Scan,
            'recorded_at' => $recordedAt,
            'effective_at' => $recordedAt,
            'latitude' => 14.5995124,
            'longitude' => 120.9842195,
            'gps_accuracy_meters' => 12.5,
            'distance_meters' => 0,
            'geofence_radius_meters' => 100,
            'geofence_status' => GeofenceStatus::Within,
            'location_source' => LocationSource::Gps,
        ];
    }

    /**
     * Assign the transaction number once the record has an ID.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (AttendanceRecord $record) {
            $record->forceFill(['transaction_number' => AttendanceRecord::formatTransactionNumber($record->id)])->save();
        });
    }

    /**
     * A time-out that closes the given time-in.
     */
    public function timeOutFor(AttendanceRecord $timeIn): static
    {
        return $this->state(fn (array $attributes) => [
            'employee_id' => $timeIn->employee_id,
            'workplace_id' => $timeIn->workplace_id,
            'type' => AttendanceType::TimeOut,
            'paired_time_in_id' => $timeIn->id,
        ]);
    }
}
