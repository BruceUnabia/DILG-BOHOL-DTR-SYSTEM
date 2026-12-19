<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\Employee;
use App\Models\Workplace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AccessCode>
 */
class AccessCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workplace_id' => Workplace::factory(),
            'token' => Str::random(48),
            'code' => strtoupper(Str::random(8)),
            'label' => null,
            'created_by' => null,
            'expires_at' => now()->addHours(12),
        ];
    }

    public function issuedTo(Employee $employee): static
    {
        return $this->state(['workplace_id' => $employee->default_workplace_id])
            ->afterCreating(function (AccessCode $code) use ($employee): void {
                AccessCodeRequest::factory()->for($employee)->create([
                    'status' => RequestStatus::Approved,
                    'reviewed_at' => now(),
                    'access_code_id' => $code->id,
                ]);
            });
    }

    public function permanentFor(Workplace $workplace): static
    {
        return $this->state([
            'workplace_id' => $workplace->id,
            'permanent_workplace_id' => $workplace->id,
            'expires_at' => null,
        ]);
    }

    /**
     * Indicate that the code has already expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subMinute(),
        ]);
    }

    /**
     * Indicate that the code was revoked by an administrator.
     */
    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'revoked_at' => now()->subMinute(),
        ]);
    }
}
