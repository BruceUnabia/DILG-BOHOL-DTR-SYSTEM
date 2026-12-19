<?php

namespace Database\Factories;

use App\Models\AccessCodeRequest;
use App\Models\Employee;
use App\Models\Workplace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AccessCodeRequest> */
class AccessCodeRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory()->state(['default_workplace_id' => Workplace::factory()]),
            'user_id' => fn (array $attributes) => Employee::query()->whereKey($attributes['employee_id'])->firstOrFail()->user_id,
            'workplace_id' => fn (array $attributes) => Employee::query()->whereKey($attributes['employee_id'])->firstOrFail()->default_workplace_id,
            'reason' => fake()->sentence(),
        ];
    }
}
