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
        ];
    }

    /**
     * Reject simulated coordinates unless the simulator is enabled on the server.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('simulated') && ! config('dtr.location_simulator_enabled')) {
                    $validator->errors()->add('simulated', 'The location simulator is disabled on this server.');
                }

                if ($this->boolean('simulated') && $this->input('latitude') === null) {
                    $validator->errors()->add('latitude', 'Simulated attendance requires coordinates.');
                }
            },
        ];
    }

    public function attendanceType(): AttendanceType
    {
        return AttendanceType::from($this->string('type')->toString());
    }

    /**
     * Build the location reading from the submitted values. Simulated readings are labelled as such.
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
            source: $this->boolean('simulated') ? LocationSource::Simulated : LocationSource::Gps,
        );
    }
}
