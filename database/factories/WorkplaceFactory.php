<?php

namespace Database\Factories;

use App\Models\Workplace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workplace>
 */
class WorkplaceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Office',
            'address' => fake()->address(),
            'latitude' => 14.5995124,
            'longitude' => 120.9842195,
            'geofence_radius_meters' => 100,
            'max_gps_accuracy_meters' => 100,
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the workplace is not accepting attendance.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
