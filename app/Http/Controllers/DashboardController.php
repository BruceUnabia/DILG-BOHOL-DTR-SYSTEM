<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceType;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AccessCodeRequest;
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
     * Pass a scanned code from the native camera entry point to the attendance screen.
     */
    public function __invoke(Request $request, DailyTimeRecord $report): Response|RedirectResponse
    {
        if (Gate::allows('admin') && $request->user()->isClusterHead()) {
            return Inertia::render('admin/ClusterDashboard', [
                'workplace' => $request->user()->workplace?->name,
            ]);
        }

        if (Gate::allows('admin')) {
            return to_route($request->user()?->isWorkplaceReviewer() ? 'admin.outside-work.index' : 'admin.dashboard');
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
        $isFieldOfficer = $request->user()->role === UserRole::FieldOfficer;
        $fieldOfficerAttendance = null;
        if ($isFieldOfficer) {
            $punches = $employee->attendanceOn($today)->orderBy('effective_at')->orderBy('id')->get();
            $fieldOfficerAttendance = [
                'date' => $today->toDateString(),
                'timeIn' => $punches->firstWhere('type', AttendanceType::TimeIn)?->effective_at->toIso8601String(),
                'timeOut' => $punches->where('type', AttendanceType::TimeOut)->last()?->effective_at->toIso8601String(),
            ];
        }
        [$morningIn, $morningOut, $afternoonIn, $afternoonOut] = $isFieldOfficer
            ? ['', '', '', '']
            : $report->rows($employee, $today, $today)[0]['punches'];

        $recent = $employee->attendanceRecords()
            ->with('workplace')
            ->latest('recorded_at')
            ->latest('id')
            ->limit(8)
            ->get();

        return [
            'employee' => [
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'position' => $employee->position,
                'workplace' => $employee->defaultWorkplace?->name,
            ],
            'canRequestCode' => (bool) $employee->defaultWorkplace?->is_active && ! isset($fieldOfficerAttendance['timeOut']),
            'isProgramCoordinator' => $request->user()->role === UserRole::ProgramCoordinator,
            'requiresMissingTimeOutCorrection' => $request->user()->role->requiresMissingTimeOutCorrection(),
            'awaitingTimeOut' => $openTimeIn !== null && $openTimeIn->effective_at->lt($today) && $openTimeIn->awaitingMissingTimeOut(),
            'accessRequest' => function () use ($employee): ?array {
                $ticket = AccessCodeRequest::latestFor($employee);
                if (! $ticket) {
                    return null;
                }

                $status = $ticket->displayStatus();

                return [
                    'id' => $ticket->id,
                    'status' => $status,
                    'created_at' => $ticket->created_at->toIso8601String(),
                    'notes' => $ticket->review_notes,
                    'reviewer' => $ticket->reviewer?->name,
                    'code' => $status === 'approved' && $employee->defaultWorkplace?->is_active ? $ticket->accessCode?->code : null,
                    'expires_at' => $ticket->accessCode?->expires_at?->toIso8601String(),
                ];
            },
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
            'scannedCode' => $request->session()->pull('scannedAttendanceCode'),
            'serverTime' => now()->toIso8601String(),
            'canSetAttendanceTime' => $isFieldOfficer,
            'fieldOfficerAttendance' => $fieldOfficerAttendance,
            'locationRequired' => $request->user()->requiresAttendanceLocation(),
        ];
    }
}
