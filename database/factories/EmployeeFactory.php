<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'employee_code' => 'EMP-'.fake()->unique()->numerify('####'),
            'full_name' => fake()->name(),
            'position' => fake()->jobTitle(),
            'department' => fake()->randomElement(['Operations', 'Finance', 'IT', 'HR']),
            'default_workplace_id' => null,
            'is_active' => true,
        ];
    }
}
