<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceType;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'attendance_record_id' => ['exclude_if:type,missing_time_in', 'nullable', Rule::requiredIf(in_array($this->input('type'), $needsRecord, true)), 'integer'],
            'proposed_time' => ['nullable', Rule::requiredIf(in_array($this->input('type'), $needsTime, true)), 'date', 'before_or_equal:now'],
            'proposed_end_time' => ['exclude_unless:type,missing_time_in', 'nullable', 'date', 'after:proposed_time', 'before_or_equal:now'],
            'proposed_details' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }

    /** Resolve the referenced record while the employee is locked for submission. */
    public function validatedAttendanceRecord(Employee $employee): ?AttendanceRecord
    {
        if ($this->correctionType() === CorrectionType::MissingTimeIn || $this->input('attendance_record_id') === null) {
            return null;
        }

        $record = $employee->attendanceRecords()->whereKey($this->integer('attendance_record_id'))->first();
        if ($record === null) {
            throw ValidationException::withMessages(['attendance_record_id' => 'Select one of your own attendance records.']);
        }

        $errors = [];
        if ($record->isVoided()) {
            $errors['attendance_record_id'][] = 'That record has already been voided.';
        }

        if ($this->correctionType() === CorrectionType::MissingTimeOut) {
            if ($record->type !== AttendanceType::TimeIn || $record->timeOut()->notVoided()->exists()) {
                $errors['attendance_record_id'][] = 'Choose the time-in that has no time-out.';
            }

            $end = $this->date('proposed_time');
            if ($end === null || ! $end->isSameDay($record->effective_at) || $end->lte($record->effective_at)) {
                $errors['proposed_time'][] = 'Choose a time after time-in on the same workday.';
            }
        }

        if ($record->correctionRequests()->whereIn('status', [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned])->exists()) {
            $errors['attendance_record_id'][] = 'There is already a pending request for this record.';
        }

        if ($this->correctionType() === CorrectionType::DuplicateAttendance) {
            $paired = $record->type === AttendanceType::TimeIn ? $record->timeOut : $record->pairedTimeIn;
            if ($paired?->correctionRequests()->where('type', CorrectionType::DuplicateAttendance)
                ->whereIn('status', [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned])->exists()) {
                $errors['attendance_record_id'][] = 'This shift has already been reported as a duplicate.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $record;
    }

    public function correctionType(): CorrectionType
    {
        return CorrectionType::from($this->string('type')->toString());
    }
}
