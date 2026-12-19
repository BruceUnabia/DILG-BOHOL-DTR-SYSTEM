<?php

namespace App\Http\Requests\Attendance;

use App\Enums\OfficialBusinessPeriod;
use App\Services\Attendance\OutsideWorkAttachments;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOutsideWorkRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $today = today();
        $latest = $today->addDays(60)->toDateString();

        return [
            'activity_name' => ['required', 'string', 'max:255'],
            'reason' => ['sometimes', 'required', 'string', 'max:2000'],
            'work_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->subDays(60)->toDateString(), 'before_or_equal:'.$latest],
            'work_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:work_date', 'before_or_equal:'.$latest],
            'start_time' => ['exclude_with:period', 'required_without:period', 'date_format:H:i'],
            'period' => ['nullable', Rule::enum(OfficialBusinessPeriod::class)],
            'end_time' => ['exclude_with:period', 'required_without:period', 'date_format:H:i', 'after:start_time'],
            'location' => ['sometimes', 'required', 'string', 'max:255'],
        ] + OutsideWorkAttachments::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['work_date' => 'From date', 'work_end_date' => 'To date'];
    }
}
