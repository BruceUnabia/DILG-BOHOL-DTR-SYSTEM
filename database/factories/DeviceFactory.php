<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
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
            'device_uuid' => fake()->uuid(),
            'user_agent' => fake()->userAgent(),
            'platform' => 'Android',
            'last_ip_address' => fake()->ipv4(),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }
}
