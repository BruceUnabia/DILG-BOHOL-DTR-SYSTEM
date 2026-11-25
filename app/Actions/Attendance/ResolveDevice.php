<?php

namespace App\Actions\Attendance;

use App\Models\Device;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ResolveDevice
{
    /**
     * Find or register the browser the employee is using, identified by a random ID the
     * browser keeps in local storage. This is a reference for administrators, not a security control.
     */
    public function handle(Employee $employee, ?string $deviceUuid, Request $request): ?Device
    {
        if ($deviceUuid === null || ! Str::isUuid($deviceUuid)) {
            return null;
        }

        $device = Device::firstOrNew([
            'employee_id' => $employee->id,
            'device_uuid' => $deviceUuid,
        ]);

        $device->fill([
            'user_agent' => $request->userAgent(),
            'platform' => $this->detectPlatform((string) $request->userAgent()),
            'last_ip_address' => $request->ip(),
            'first_seen_at' => $device->first_seen_at ?? now(),
            'last_seen_at' => now(),
        ])->save();

        return $device;
    }

    private function detectPlatform(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown',
        };
    }
}
