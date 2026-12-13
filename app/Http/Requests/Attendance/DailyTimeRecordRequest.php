<?php

namespace App\Http\Requests\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class DailyTimeRecordRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'required_with:date_to', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_with:date_from', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function dateRange(bool $includeRestOfMonth = false): array
    {
        $dates = $this->validated();
        $today = CarbonImmutable::today();
        $start = isset($dates['date_from']) ? CarbonImmutable::parse($dates['date_from']) : $today->startOfMonth();
        $end = isset($dates['date_to']) ? CarbonImmutable::parse($dates['date_to']) : ($includeRestOfMonth ? $today->endOfMonth()->startOfDay() : $today);

        if ($start->diffInDays($end) > 30) {
            throw ValidationException::withMessages(['date_to' => 'Choose a date range of up to 31 days.']);
        }

        return [$start, $end];
    }
}
