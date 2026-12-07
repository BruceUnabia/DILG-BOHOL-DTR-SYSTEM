<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with a demo administrator, one workplace and three employees.
     *
     * Every demo account uses the password "password". Change the workplace coordinates
     * in Admin > Workplaces to your real office before testing the geofence.
     */
    public function run(): void
    {
        User::factory()->create([
            'role' => UserRole::HumanResources,
            'name' => 'DTR Administrator',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
        ]);

        $workplace = Workplace::create([
            'name' => 'Main Office',
            'address' => 'Update to your office address',
            'latitude' => 14.5995124,
            'longitude' => 120.9842195,
            'geofence_radius_meters' => config('dtr.default_geofence_radius_meters'),
            'max_gps_accuracy_meters' => config('dtr.default_max_gps_accuracy_meters'),
        ]);

        $employees = [
            ['EMP-001', 'Juan Dela Cruz', 'employee1@example.com', 'Field Technician'],
            ['EMP-002', 'Maria Santos', 'employee2@example.com', 'Accounting Clerk'],
            ['EMP-003', 'Jose Reyes', 'employee3@example.com', 'IT Support'],
        ];

        foreach ($employees as [$code, $name, $email, $position]) {
            $user = User::factory()->create([
                'name' => $name,
                'email' => $email,
                'role' => UserRole::Employee,
                'password' => Hash::make('password'),
            ]);

            Employee::create([
                'user_id' => $user->id,
                'employee_code' => $code,
                'full_name' => $name,
                'position' => $position,
                'default_workplace_id' => $workplace->id,
            ]);
        }
    }
}
