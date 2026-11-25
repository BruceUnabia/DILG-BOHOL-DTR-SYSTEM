<?php

namespace App\Http\Resources;

use App\Models\CorrectionRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CorrectionRequest
 */
class CorrectionRequestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'reason' => $this->reason,
            'proposed_time' => $this->proposed_time?->toIso8601String(),
            'proposed_end_time' => $this->proposed_end_time?->toIso8601String(),
            'proposed_details' => $this->proposed_details,
            'original_values' => $this->original_values,
            'status' => $this->status->value,
            'review_notes' => $this->review_notes,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'attendance_record' => $this->whenLoaded('attendanceRecord', fn () => $this->attendanceRecord
                ? AttendanceRecordResource::make($this->attendanceRecord)->resolve($request)
                : null),
            'resulting_attendance_record_id' => $this->resulting_attendance_record_id,
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->id,
                'employee_code' => $this->employee->employee_code,
                'full_name' => $this->employee->full_name,
            ]),
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
        ];
    }
}
