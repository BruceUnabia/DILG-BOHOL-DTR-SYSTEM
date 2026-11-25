<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceType;
use App\Enums\RequestStatus;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Send administrators to the admin dashboard and show employees their attendance screen.
     *
     * Also serves /attend?c=… (the URL inside the workplace QR code), passing the scanned code
     * to the page so attendance can start straight away.
     */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        if (Gate::allows('admin')) {
            return to_route('admin.dashboard');
        }

        $employee = $request->user()?->employee;

        if ($employee === null || Gate::denies('employee')) {
            return Inertia::render('employee/NoProfile');
        }

        return Inertia::render('employee/Dashboard', $this->employeeProps($employee, $request));
    }

    /**
     * @return array<string, mixed>
     */
    private function employeeProps(Employee $employee, Request $request): array
    {
        $employee->load('defaultWorkplace');
        $openTimeIn = $employee->openTimeIn()?->load('workplace');

        $today = $employee->attendanceRecords()
            ->notVoided()
            ->with(['workplace', 'photo'])
            ->whereDate('recorded_at', today())
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get();

        $recent = $employee->attendanceRecords()
            ->with(['workplace', 'photo'])
            ->latest('recorded_at')
            ->latest('id')
            ->limit(8)
            ->get();

        $awaitingPhoto = $employee->attendanceRecords()
            ->notVoided()
            ->with('workplace')
            ->where('type', AttendanceType::TimeOut)
            ->where('recorded_at', '>=', now()->subDay())
            ->whereDoesntHave('photo')
            ->latest('recorded_at')
            ->first();

        $simulatorEnabled = config()->boolean('dtr.location_simulator_enabled');
        $scannedCode = $request->query('c');

        return [
            'employee' => [
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'position' => $employee->position,
                'workplace' => $employee->defaultWorkplace?->name,
            ],
            'openTimeIn' => $openTimeIn ? AttendanceRecordResource::make($openTimeIn)->resolve($request) : null,
            'todayTimeIn' => ($first = $today->firstWhere('type', AttendanceType::TimeIn)) ? AttendanceRecordResource::make($first)->resolve($request) : null,
            'todayTimeOut' => ($last = $today->where('type', AttendanceType::TimeOut)->last()) ? AttendanceRecordResource::make($last)->resolve($request) : null,
            'recent' => AttendanceRecordResource::collection($recent)->resolve($request),
            'awaitingPhoto' => $awaitingPhoto ? AttendanceRecordResource::make($awaitingPhoto)->resolve($request) : null,
            'pendingRequests' => [
                'corrections' => $employee->correctionRequests()->where('status', RequestStatus::Pending)->count(),
                'outsideWork' => $employee->outsideWorkRecords()->where('status', RequestStatus::Pending)->count(),
            ],
            'scannedCode' => is_string($scannedCode) ? $scannedCode : null,
            'simulator' => $simulatorEnabled ? [
                'latitude' => $employee->defaultWorkplace?->latitude,
                'longitude' => $employee->defaultWorkplace?->longitude,
                'radius' => $employee->defaultWorkplace?->geofence_radius_meters,
            ] : null,
            'serverTime' => now()->toIso8601String(),
        ];
    }
}
