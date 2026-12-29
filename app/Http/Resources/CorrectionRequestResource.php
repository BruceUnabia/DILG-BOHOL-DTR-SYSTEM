<?php

namespace App\Http\Resources;

use App\Enums\AttendanceType;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Models\CorrectionRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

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
        $user = $request->user();
        $isStaff = $user?->can('admin') === true;
        $pairedTime = null;
        if ($isStaff && $this->type === CorrectionType::DuplicateAttendance && $this->relationLoaded('attendanceRecord') && $this->attendanceRecord) {
            $record = $this->attendanceRecord;
            $relation = $record->type === AttendanceType::TimeIn ? 'timeOut' : 'pairedTimeIn';
            $pair = $record->relationLoaded($relation) ? $record->getRelation($relation) : null;
            if ($pair && $pair->employee_id === $this->employee_id && $user->canAccessWorkplace($pair->workplace_id)
                && (! $pair->isVoided() || $this->status === RequestStatus::Approved)) {
                $pairedTime = $pair->effective_at->toIso8601String();
            }
        }

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'work_date' => $this->when($this->relationLoaded('resultingAttendanceRecord') && $this->relationLoaded('attendanceRecord'),
                fn () => ($this->resultingAttendanceRecord?->effective_at ?? $this->attendanceRecord?->effective_at ?? $this->proposed_time)?->toDateString()),
            'type_label' => $this->type->label(),
            'reason' => $this->reason,
            'proposed_time' => $this->proposed_time?->toIso8601String(),
            'proposed_end_time' => $this->proposed_end_time?->toIso8601String(),
            'original_values' => $this->when($isStaff, fn () => $user?->can('monitor-attendance') || $this->original_values === null
                ? $this->original_values
                : Arr::only($this->original_values, ['transaction_number', 'type', 'recorded_at', 'effective_at', 'voided_at'])),
            'status' => $this->status->value,
            ...($isStaff ? [
                'paired_time' => $pairedTime,
                'review_stage' => $this->status->reviewStage($this->employee->attendanceRole()),
                'can_review' => $this->employee->requestAwaitsReview($user, $this->status),
                'can_return' => $user->isHumanResources() && $this->status === RequestStatus::Endorsed && $this->employee->requestAwaitsReview($user, $this->status),
                'review_notes' => $this->review_notes,
                'rejection_reason' => $this->rejection_reason,
                'reviewed_at' => $this->reviewed_at?->toIso8601String(),
                'endorsed_at' => $this->endorsed_at?->toIso8601String(),
                'endorsement_notes' => $this->endorsement_notes,
                'endorser' => $this->whenLoaded('endorser', fn () => $this->endorser?->name),
                'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            ] : [
                ...$this->resource->employeeProgress($user->role),
                'original_time' => $this->original_values['effective_at'] ?? null,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'attendance_record' => $this->whenLoaded('attendanceRecord', fn () => $this->attendanceRecord
                ? AttendanceRecordResource::make($this->attendanceRecord)->resolve($request)
                : null),
            'resulting_attendance_record_id' => $this->resulting_attendance_record_id,
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->id,
                'employee_code' => $this->employee->employee_code,
                'full_name' => $this->employee->full_name,
                'assigned_office' => $this->when($this->employee->relationLoaded('defaultWorkplace'), fn () => $this->employee->defaultWorkplace?->name),
            ]),
        ];
    }
}
