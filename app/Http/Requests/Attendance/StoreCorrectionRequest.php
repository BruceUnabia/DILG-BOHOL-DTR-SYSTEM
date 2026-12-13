<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceType;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Models\AttendanceRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCorrectionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $needsRecord = [CorrectionType::MissingTimeOut->value, CorrectionType::IncorrectAttendance->value, CorrectionType::DuplicateAttendance->value];
        $needsTime = [CorrectionType::MissingTimeIn->value, CorrectionType::MissingTimeOut->value, CorrectionType::IncorrectAttendance->value];

        return [
            'type' => ['required', Rule::enum(CorrectionType::class)],
            'attendance_record_id' => ['nullable', Rule::requiredIf(in_array($this->input('type'), $needsRecord, true)), 'integer'],
            'proposed_time' => ['nullable', Rule::requiredIf(in_array($this->input('type'), $needsTime, true)), 'date', 'before_or_equal:now'],
            'proposed_end_time' => ['nullable', 'date', 'after:proposed_time', 'before_or_equal:now'],
            'proposed_details' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * The referenced record must belong to the employee and suit the correction type.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->input('attendance_record_id') === null) {
                    return;
                }

                $record = $this->attendanceRecord();

                if ($record === null) {
                    $validator->errors()->add('attendance_record_id', 'Select one of your own attendance records.');

                    return;
                }

                if ($record->isVoided()) {
                    $validator->errors()->add('attendance_record_id', 'That record has already been voided.');
                }

                if ($this->correctionType() === CorrectionType::MissingTimeOut
                    && ($record->type !== AttendanceType::TimeIn || $record->timeOut()->whereNull('voided_at')->exists())) {
                    $validator->errors()->add('attendance_record_id', 'Choose the time-in that has no time-out.');
                }

                if ($this->correctionType() === CorrectionType::MissingTimeOut) {
                    $end = $this->date('proposed_time');
                    if ($end === null || ! $end->isSameDay($record->effective_at) || $end->lte($record->effective_at)) {
                        $validator->errors()->add('proposed_time', 'Choose a time after time-in on the same workday.');
                    }
                }

                if ($record->correctionRequests()->whereIn('status', [RequestStatus::Pending, RequestStatus::Endorsed])->exists()) {
                    $validator->errors()->add('attendance_record_id', 'There is already a pending request for this record.');
                }
            },
        ];
    }

    public function correctionType(): CorrectionType
    {
        return CorrectionType::from($this->string('type')->toString());
    }

    public function attendanceRecord(): ?AttendanceRecord
    {
        if ($this->input('attendance_record_id') === null) {
            return null;
        }

        return AttendanceRecord::query()
            ->whereKey($this->integer('attendance_record_id'))
            ->where('employee_id', $this->user()?->employee?->id)
            ->first();
    }
}
