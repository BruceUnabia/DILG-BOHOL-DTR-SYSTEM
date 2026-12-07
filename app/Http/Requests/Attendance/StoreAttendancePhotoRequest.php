<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceType;
use App\Models\AttendanceRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

class StoreAttendancePhotoRequest extends FormRequest
{
    /**
     * Only the employee who recorded the time-out may attach its verification photo.
     */
    public function authorize(): bool
    {
        $record = $this->attendanceRecord();
        $employee = $this->user()?->employee;

        return $employee !== null && $record->employee_id === $employee->id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * "image" and "dimensions" both inspect the actual file contents, not the browser's claimed type.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $min = config()->integer('dtr.photos.min_dimension');
        $max = config()->integer('dtr.photos.max_dimension');

        return [
            'photo' => [
                'required',
                File::image()
                    ->types(['jpeg', 'jpg', 'png', 'webp'])
                    ->max(config()->integer('dtr.photos.max_upload_kilobytes'))
                    ->dimensions(Rule::dimensions()->minWidth($min)->minHeight($min)->maxWidth($max)->maxHeight($max)),
                'mimetypes:image/jpeg,image/png,image/webp',
            ],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $record = $this->attendanceRecord();

                if ($record->type !== AttendanceType::TimeOut) {
                    $validator->errors()->add('photo', 'Verification photos are taken after a time-out.');
                } elseif ($record->isVoided()) {
                    $validator->errors()->add('photo', 'This attendance record has been voided.');
                } elseif ($record->face_verified_at !== null) {
                    $validator->errors()->add('photo', 'This time-out was verified during capture.');
                } elseif ($record->photo()->exists()) {
                    $validator->errors()->add('photo', 'A verification photo was already submitted for this time-out.');
                }
            },
        ];
    }

    public function attendanceRecord(): AttendanceRecord
    {
        /** @var AttendanceRecord $record */
        $record = $this->route('attendanceRecord');

        return $record;
    }
}
