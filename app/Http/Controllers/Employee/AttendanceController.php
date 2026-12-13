<?php

namespace App\Http\Controllers\Employee;

use App\Actions\Attendance\RecordAttendance;
use App\Actions\Attendance\ResolveDevice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\DailyTimeRecordRequest;
use App\Http\Requests\Attendance\RedeemAccessCodeRequest;
use App\Http\Requests\Attendance\StoreAttendanceRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\Attendance\AccessCodeService;
use App\Services\Attendance\AttendanceTicket;
use App\Services\Attendance\DailyTimeRecord;
use App\Services\Attendance\FaceVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    /**
     * Validate a scanned QR code or typed access code and unlock one attendance submission.
     */
    public function access(RedeemAccessCodeRequest $request, AccessCodeService $accessCodes): JsonResponse
    {
        $employee = $this->employee($request);
        $redemption = $accessCodes->redeem($request->string('code')->toString(), $employee, $request);

        if (! $redemption->accepted() || $redemption->accessCode === null) {
            throw ValidationException::withMessages(['code' => $redemption->result->message()]);
        }

        $ticket = AttendanceTicket::issue($request->session(), $employee, $redemption->accessCode);

        return response()->json([
            'workplace' => [
                'id' => $redemption->accessCode->workplace->id,
                'name' => $redemption->accessCode->workplace->name,
            ],
            'expires_at' => $ticket->expiresAt->toIso8601String(),
            'face_turn' => config()->boolean('dtr.face_verification.required') ? $ticket->faceTurn : null,
        ]);
    }

    /**
     * Record a time-in or time-out. Requires a ticket from a successful scan in this session.
     */
    public function store(StoreAttendanceRequest $request, RecordAttendance $recordAttendance, ResolveDevice $resolveDevice, FaceVerification $faces): JsonResponse
    {
        $employee = $this->employee($request);
        $ticket = AttendanceTicket::current($request->session(), $employee);

        if ($ticket === null) {
            throw ValidationException::withMessages([
                'code' => 'Scan the workplace QR code (or enter the access code) before recording attendance.',
            ]);
        }

        $faceTemplate = null;
        if (config()->boolean('dtr.face_verification.required')) {
            $faceTemplate = $employee->face_template;
            $faces->verify($faceTemplate, $request->file('face_capture'), $request->file('face_followup'), $ticket->faceTurn);
        }

        $record = $recordAttendance->handle(
            $employee,
            $request->attendanceType(),
            $ticket,
            $request->locationReading(),
            $resolveDevice->handle($employee, $request->input('device_id'), $request),
            $request->ip(),
            $faceTemplate,
        );

        AttendanceTicket::consume($request->session());

        return AttendanceRecordResource::make($record->load('workplace'))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * The employee's full attendance history.
     */
    public function history(Request $request): Response
    {
        $employee = $this->employee($request);

        return Inertia::render('employee/History', [
            'records' => AttendanceRecordResource::collection(
                $employee->attendanceRecords()
                    ->with(['workplace', 'timeOut'])
                    ->latest('recorded_at')
                    ->latest('id')
                    ->paginate(20),
            ),
        ]);
    }

    public function dailyTimeRecord(DailyTimeRecordRequest $request, DailyTimeRecord $report): Response
    {
        $employee = $this->employee($request);
        [$start, $end] = $request->dateRange();

        return Inertia::render('employee/DailyTimeRecord', [
            'name' => $employee->full_name,
            'code' => $employee->employee_code,
            'rows' => $report->rows($employee, $start, $end),
            'filters' => ['date_from' => $start->toDateString(), 'date_to' => $end->toDateString()],
            'period' => $report->periodLabel($start, $end),
        ]);
    }

    public function downloadDailyTimeRecord(DailyTimeRecordRequest $request, DailyTimeRecord $report): StreamedResponse
    {
        $employee = $this->employee($request);
        [$start, $end] = $request->dateRange();
        $filename = sprintf('DTR-%s-%s-to-%s.csv', Str::slug($employee->employee_code), $start->toDateString(), $end->toDateString());
        $records = $report->csv($employee->full_name, $report->periodLabel($start, $end), $report->rows($employee, $start, $end));

        AuditLog::record('dtr.exported', $employee, newValues: [
            'format' => 'csv',
            'employee_id' => $employee->id,
            'workplace_id' => null,
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
        ]);

        return $report->downloadCsv($records, $filename);
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if($employee === null, 403);

        return $employee;
    }
}
