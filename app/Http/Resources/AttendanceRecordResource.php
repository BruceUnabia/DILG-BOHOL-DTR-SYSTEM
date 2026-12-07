<?php

namespace App\Http\Resources;

use App\Enums\LocationSource;
use App\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AttendanceRecord
 */
class AttendanceRecordResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'transaction_number' => $this->transaction_number,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'source' => $this->source->value,
            'recorded_at' => $this->recorded_at->toIso8601String(),
            'effective_at' => $this->effective_at->toIso8601String(),
            'is_adjusted' => ! $this->effective_at->equalTo($this->recorded_at),
            ...($user?->can('monitor-attendance') === true ? [
                'face_verified_at' => $this->face_verified_at?->toIso8601String(),
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'gps_accuracy_meters' => $this->gps_accuracy_meters,
                'distance_meters' => $this->distance_meters,
                'geofence_radius_meters' => $this->geofence_radius_meters,
                'geofence_status' => $this->geofence_status->value,
                'location_source' => $this->location_source->value,
                'is_simulated' => $this->location_source === LocationSource::Simulated,
                'location_error' => $this->location_error,
                'void_reason' => $this->void_reason,
            ] : []),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'workplace' => $this->whenLoaded('workplace', fn () => [
                'id' => $this->workplace->id,
                'name' => $this->workplace->name,
            ]),
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->id,
                'employee_code' => $this->employee->employee_code,
                'full_name' => $this->employee->full_name,
            ]),
            // Resolved inline so the photo is a plain object in both JSON responses and Inertia props.
            'photo' => $this->when(
                $user?->can('hr') === true,
                fn () => $this->whenLoaded('photo', fn () => $this->photo ? AttendancePhotoResource::make($this->photo)->resolve($request) : null),
            ),
            'has_time_out' => $this->whenLoaded('timeOut', fn () => $this->timeOut !== null && ! $this->timeOut->isVoided()),
        ];
    }
}
