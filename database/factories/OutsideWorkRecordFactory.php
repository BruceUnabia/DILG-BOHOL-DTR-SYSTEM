<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutsideWorkRecord>
 */
class OutsideWorkRecordFactory extends Factory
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
            'activity_name' => fake()->randomElement(['Client meeting', 'Site inspection', 'Training seminar']),
            'reason' => fake()->sentence(),
            'work_date' => today(),
            'start_time' => '09:00',
            'end_time' => '12:00',
            'location' => fake()->city(),
            'remarks' => null,
        ];
    }
}
