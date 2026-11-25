<?php

namespace Database\Factories;

use App\Enums\CorrectionType;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CorrectionRequest>
 */
class CorrectionRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'attendance_record_id' => null,
            'type' => CorrectionType::MissingTimeOut,
            'reason' => 'Forgot to time out before leaving.',
            'proposed_time' => today()->setTime(17, 0),
            'proposed_details' => null,
            'original_values' => null,
        ];
    }
}
