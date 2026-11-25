<?php

namespace Database\Factories;

use App\Enums\AttendanceType;
use App\Enums\PhotoReviewStatus;
use App\Enums\PhotoUploadStatus;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendancePhoto>
 */
class AttendancePhotoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attendance_record_id' => AttendanceRecord::factory()->state(['type' => AttendanceType::TimeOut]),
            'employee_id' => fn (array $attributes) => AttendanceRecord::query()->whereKey($attributes['attendance_record_id'])->value('employee_id'),
            'original_filename' => 'selfie.jpg',
            'processed_filename' => 'DTR-00001_TIME-OUT.jpg',
            'storage_path' => 'attendance-photos/'.fake()->uuid().'.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 120_000,
            'width' => 960,
            'height' => 1280,
            'sha256' => hash('sha256', fake()->uuid()),
            'original_sha256' => hash('sha256', fake()->uuid()),
            'received_at' => now(),
            'upload_status' => PhotoUploadStatus::AwaitingUpload,
            'review_status' => PhotoReviewStatus::PendingReview,
        ];
    }

    /**
     * Indicate that the last upload attempt failed.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'upload_status' => PhotoUploadStatus::Failed,
        ])->afterCreating(function (AttendancePhoto $photo) {
            $photo->forceFill(['upload_attempts' => 5, 'last_upload_error' => 'Simulated failure'])->save();
        });
    }
}
