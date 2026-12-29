<?php

namespace App\Http\Controllers\Employee;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreCorrectionRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Http\Resources\CorrectionRequestResource;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Services\Attendance\CorrectionSchedule;
use App\Services\Attendance\RequestHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CorrectionRequestController extends Controller
{
    public function index(Request $request, RequestHistory $history): Response
    {
        $employee = $this->employee($request);

        $selectedRecordId = $request->integer('record');

        $page = $history->page($request, $employee->correctionRequests()->getQuery()->with(['attendanceRecord', 'resultingAttendanceRecord:id,effective_at']));

        return Inertia::render('employee/Corrections', [
            'filters' => $page['filters'],
            'requests' => CorrectionRequestResource::collection(
                $page['items'],
            ),
            'records' => AttendanceRecordResource::collection(
                $employee->attendanceRecords()
                    ->notVoided()
                    ->with(['workplace', 'timeOut', 'latestCorrectionRequest'])
                    ->where(fn (Builder $query) => $query
                        ->where('recorded_at', '>=', now()->subDays(45))
                        ->orWhereKey($selectedRecordId))
                    ->latest('recorded_at')
                    ->get(),
            ),
            'isFieldOfficer' => $employee->attendanceRole() === UserRole::FieldOfficer,
            'selectedRecordId' => $selectedRecordId ?: null,
            'prefillMissingTimeOut' => $request->input('type') === 'missing_time_out',
        ]);
    }

    public function store(StoreCorrectionRequest $request): RedirectResponse
    {
        $employee = $this->employee($request);

        $correction = DB::transaction(function () use ($employee, $request): CorrectionRequest {
            $lockedEmployee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $record = $request->validatedAttendanceRecord($lockedEmployee);

            $correction = $lockedEmployee->correctionRequests()->make([
                'attendance_record_id' => $record?->id,
                'type' => $request->correctionType(),
                'reason' => $request->string('reason')->toString(),
                'proposed_time' => $request->date('proposed_time'),
                'proposed_end_time' => $request->validated('proposed_end_time') ? $request->date('proposed_end_time') : null,
                'original_values' => $record?->only([
                    'transaction_number', 'type', 'recorded_at', 'effective_at', 'geofence_status', 'voided_at',
                ]),
            ]);
            $correction->setRelation('attendanceRecord', $record);
            CorrectionSchedule::validate($lockedEmployee, $correction);
            $correction->save();

            return $correction;
        });

        $workday = $correction->attendanceRecord?->effective_at ?? $correction->proposed_time;
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $correction->type->label().' submitted for '.$workday->format('M j, Y').'. '.RequestStatus::Pending->reviewStage($employee->attendanceRole()).'.',
            'requestUrl' => route('corrections.index', ['request_id' => $correction->id], false),
        ]);

        if ($employee->attendanceRole()->requiresMissingTimeOutCorrection() && $request->input('type') === 'missing_time_out') {
            return to_route('dashboard');
        }

        return to_route('corrections.index', Arr::only($request->query(), ['page', 'date_from', 'date_to', 'status', 'correction_type', 'request_id']));
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if($employee === null, 403);

        return $employee;
    }
}
