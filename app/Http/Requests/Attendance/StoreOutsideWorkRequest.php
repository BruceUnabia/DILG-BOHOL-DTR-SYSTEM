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
        return [
            'activity_name' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
            'work_date' => ['required', 'date', 'after_or_equal:'.now()->subDays(60)->toDateString(), 'before_or_equal:'.now()->addDays(60)->toDateString()],
            'start_time' => ['exclude_with:period', 'required_without:period', 'date_format:H:i'],
            'period' => ['nullable', Rule::enum(OfficialBusinessPeriod::class)],
            'end_time' => ['exclude_with:period', 'required_without:period', 'date_format:H:i', 'after:start_time'],
            'location' => ['required', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ] + OutsideWorkAttachments::rules();
    }
}
