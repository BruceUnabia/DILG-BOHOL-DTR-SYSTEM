<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceType;
use App\Enums\GeofenceStatus;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $attendance = AttendanceRecord::query()->when($user->isOfficeAdmin(), fn (Builder $query) => $query->where('workplace_id', $user->workplace_id));
        $employees = Employee::query()->when($user->isOfficeAdmin(), fn (Builder $query) => $query->where('default_workplace_id', $user->workplace_id));
        $serverTime = now();
        $today = (clone $attendance)->notVoided()->whereDate('recorded_at', $serverTime);
        $reviewStatus = $user->isHumanResources() ? RequestStatus::Endorsed : RequestStatus::Pending;

        return Inertia::render('admin/Dashboard', [
            'serverTime' => $serverTime->toIso8601String(),
            'stats' => [
                'pendingAccessCodes' => $user->isHumanResources() ? AccessCodeRequest::where('status', RequestStatus::Pending)->count() : null,
                'totalEmployees' => (clone $employees)->where('is_active', true)->count(),
                'todayTimeIns' => (clone $today)->where('type', AttendanceType::TimeIn)->count(),
                'todayTimeOuts' => (clone $today)->where('type', AttendanceType::TimeOut)->count(),
                'currentlyClockedIn' => (clone $attendance)
                    ->notVoided()
                    ->where('type', AttendanceType::TimeIn)
                    ->whereDoesntHave('timeOut', fn ($query) => $query->whereNull('voided_at'))
                    ->distinct()
                    ->count('employee_id'),
                'outsideToday' => (clone $today)->where('geofence_status', GeofenceStatus::Outside)->count(),
                'unverifiedToday' => (clone $today)->where('geofence_status', GeofenceStatus::Unverified)->count(),
                'pendingCorrections' => CorrectionRequest::query()->whereIn('employee_id', (clone $employees)->select('id'))->where('status', $reviewStatus)->count(),
                'pendingOutsideWork' => OutsideWorkRecord::query()->whereIn('employee_id', (clone $employees)->select('id'))->where('status', $reviewStatus)->count(),
            ],
            'recentRecords' => AttendanceRecordResource::collection(
                $attendance
                    ->with(['employee.defaultWorkplace:id,name', 'workplace'])
                    ->latest('recorded_at')
                    ->latest('id')
                    ->limit(10)
                    ->get(),
            ),
        ]);
    }
}
