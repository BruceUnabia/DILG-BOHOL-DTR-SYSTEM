<?php

namespace App\Models;

use App\Enums\PhotoReviewStatus;
use App\Enums\PhotoUploadStatus;
use Database\Factories\AttendancePhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $attendance_record_id
 * @property int $employee_id
 * @property string $original_filename
 * @property string $processed_filename
 * @property string $storage_path
 * @property string $mime_type
 * @property int $file_size
 * @property int $width
 * @property int $height
 * @property string $sha256
 * @property string $original_sha256
 * @property Carbon $received_at
 * @property PhotoUploadStatus $upload_status
 * @property PhotoReviewStatus $review_status
 * @property string|null $drive_file_id
 * @property string|null $drive_folder_id
 * @property string|null $drive_folder_path
 * @property string|null $drive_web_view_link
 * @property string|null $drive_md5_checksum
 * @property Carbon|null $uploaded_at
 * @property int $upload_attempts
 * @property Carbon|null $last_upload_attempt_at
 * @property string|null $last_upload_error
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AttendanceRecord $attendanceRecord
 * @property-read Employee $employee
 */
#[Fillable([
    'attendance_record_id', 'employee_id', 'original_filename', 'processed_filename', 'storage_path',
    'mime_type', 'file_size', 'width', 'height', 'sha256', 'original_sha256', 'received_at',
    'upload_status', 'review_status',
])]
#[Hidden(['storage_path'])]
class AttendancePhoto extends Model
{
    /** @use HasFactory<AttendancePhotoFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'upload_status' => PhotoUploadStatus::class,
            'review_status' => PhotoReviewStatus::class,
            'received_at' => 'datetime',
            'uploaded_at' => 'datetime',
            'last_upload_attempt_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'file_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'upload_attempts' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AttendanceRecord, $this>
     */
    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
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

    public function isUploaded(): bool
    {
        return $this->upload_status === PhotoUploadStatus::Uploaded && $this->drive_file_id !== null;
    }
}
