<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceType;
use App\Enums\LocationSource;
use App\Services\Geofence\LocationReading;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAttendanceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(AttendanceType::class)],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'location_error' => ['nullable', 'string', 'max:255'],
            'simulated' => ['sometimes', 'boolean'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'face_capture' => [
                config()->boolean('dtr.face_verification.required') ? 'required' : 'nullable',
                'image', 'mimes:jpeg,png', 'max:2048', 'dimensions:min_width=240,min_height=240,max_width=4096,max_height=4096',
            ],
            'face_followup' => [
                config()->boolean('dtr.face_verification.required') ? 'required' : 'nullable',
                'image', 'mimes:jpeg,png', 'max:2048', 'dimensions:min_width=240,min_height=240,max_width=4096,max_height=4096',
            ],
        ];
    }

    /**
     * Reserve simulated locations for seeded records.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('simulated')) {
                    $validator->errors()->add('simulated', 'Simulated locations are not accepted for attendance.');
                }
            },
        ];
    }

    public function attendanceType(): AttendanceType
    {
        return AttendanceType::from($this->string('type')->toString());
    }

    /**
     * Build the location reading from the submitted values.
     */
    public function locationReading(): LocationReading
    {
        if ($this->input('latitude') === null || $this->input('longitude') === null) {
            return LocationReading::unavailable($this->input('location_error') ?? 'No coordinates provided');
        }

        return new LocationReading(
            latitude: $this->float('latitude'),
            longitude: $this->float('longitude'),
            accuracyMeters: $this->input('accuracy') === null ? null : $this->float('accuracy'),
            source: LocationSource::Gps,
        );
    }
}
