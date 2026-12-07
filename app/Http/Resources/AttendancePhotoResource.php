<?php

namespace App\Http\Resources;

use App\Models\AttendancePhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AttendancePhoto
 */
class AttendancePhotoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($request->user()?->can('hr') !== true) {
            return [
                'id' => $this->id,
                'processed_filename' => $this->processed_filename,
                'upload_status' => $this->upload_status->value,
            ];
        }

        return [
            'id' => $this->id,
            'attendance_record_id' => $this->attendance_record_id,
            'original_filename' => $this->original_filename,
            'processed_filename' => $this->processed_filename,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'width' => $this->width,
            'height' => $this->height,
            'sha256' => $this->sha256,
            'received_at' => $this->received_at->toIso8601String(),
            'upload_status' => $this->upload_status->value,
            'upload_status_label' => $this->upload_status->label(),
            'review_status' => $this->review_status->value,
            'review_status_label' => $this->review_status->label(),
            'drive_file_id' => $this->drive_file_id,
            'drive_folder_id' => $this->drive_folder_id,
            'drive_folder_path' => $this->drive_folder_path,
            'uploaded_at' => $this->uploaded_at?->toIso8601String(),
            'upload_attempts' => $this->upload_attempts,
            'last_upload_error' => $this->last_upload_error,
            'drive_web_view_link' => $this->drive_web_view_link,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_notes' => $this->review_notes,
        ];
    }
}
