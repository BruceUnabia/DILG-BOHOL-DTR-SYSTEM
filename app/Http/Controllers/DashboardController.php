<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\Employee;
use App\Services\Attendance\DailyTimeRecord;
use Carbon\CarbonImmutable;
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
    public function __invoke(Request $request, DailyTimeRecord $report): Response|RedirectResponse
    {
        if (Gate::allows('admin')) {
            return to_route($request->user()?->isOfficeAdmin() ? 'admin.outside-work.index' : 'admin.dashboard');
        }

        $employee = $request->user()?->employee;

        if ($employee === null || Gate::denies('employee')) {
            return Inertia::render('employee/NoProfile');
        }

        return Inertia::render('employee/Dashboard', $this->employeeProps($employee, $request, $report));
    }

    /**
     * @return array<string, mixed>
     */
    private function employeeProps(Employee $employee, Request $request, DailyTimeRecord $report): array
    {
        $employee->load('defaultWorkplace');
        $openTimeIn = $employee->openTimeIn()?->load('workplace');

        $today = CarbonImmutable::today();
        [$morningIn, $morningOut, $afternoonIn, $afternoonOut] = $report->rows($employee, $today, $today)[0]['punches'];

        $recent = $employee->attendanceRecords()
            ->with('workplace')
            ->latest('recorded_at')
            ->latest('id')
            ->limit(8)
            ->get();

        $scannedCode = $request->query('c');

        return [
            'employee' => [
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'position' => $employee->position,
                'workplace' => $employee->defaultWorkplace?->name,
            ],
            'openTimeIn' => $openTimeIn ? AttendanceRecordResource::make($openTimeIn)->resolve($request) : null,
            'todayAttendance' => [
                'morning' => ['timeIn' => $morningIn ?: null, 'timeOut' => $morningOut ?: null],
                'afternoon' => ['timeIn' => $afternoonIn ?: null, 'timeOut' => $afternoonOut ?: null],
            ],
            'recent' => AttendanceRecordResource::collection($recent)->resolve($request),
            'pendingRequests' => [
                'corrections' => $employee->correctionRequests()->whereIn('status', [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned])->count(),
                'outsideWork' => $employee->outsideWorkRecords()->whereIn('status', [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned])->count(),
            ],
            'scannedCode' => is_string($scannedCode) ? $scannedCode : null,
            'serverTime' => now()->toIso8601String(),
            'faceVerificationRequired' => config()->boolean('dtr.face_verification.required'),
        ];
    }
}
