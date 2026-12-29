<?php

namespace App\Http\Controllers\Employee;

use App\Actions\Attendance\RecordAttendance;
use App\Actions\Attendance\ResolveDevice;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\DailyTimeRecordRequest;
use App\Http\Requests\Attendance\RedeemAccessCodeRequest;
use App\Http\Requests\Attendance\StoreAttendanceRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Employee;
use App\Services\Attendance\AccessCodeService;
use App\Services\Attendance\AttendancePhotoStorage;
use App\Services\Attendance\AttendanceTicket;
use App\Services\Attendance\DailyTimeRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class AttendanceController extends Controller
{
    public function scan(Request $request): RedirectResponse
    {
        $code = $request->query('c');
        if ($request->user()->can('employee') && is_string($code) && strlen($code) <= 64) {
            $request->session()->flash('scannedAttendanceCode', $code);
        }

        return to_route('dashboard');
    }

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
            'reference' => $ticket->reference,
            'expires_at' => $ticket->expiresAt->toIso8601String(),
        ]);
    }

    /** Look up the committed capture independently of the original browser session. */
    public function receipt(Request $request, string $reference): JsonResponse
    {
        $record = $this->employee($request)->attendanceRecords()
            ->whereHas('photo', fn (Builder $query) => $query->where('storage_path', 'like', AttendancePhotoStorage::DIRECTORY.$reference.'-%'))
            ->with('workplace')->first();

        return response()->json([
            'data' => $record ? AttendanceRecordResource::make($record)->resolve($request) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Record a time-in or time-out. Requires a ticket from a successful scan in this session.
     */
    public function store(StoreAttendanceRequest $request, RecordAttendance $recordAttendance, ResolveDevice $resolveDevice, AttendancePhotoStorage $photos): JsonResponse
    {
        $employee = $this->employee($request);
        $ticket = AttendanceTicket::current($request->session(), $employee);

        if ($ticket === null || ($request->has('reference') && $request->validated('reference') !== $ticket->reference)) {
            throw ValidationException::withMessages([
                'code' => 'Scan the workplace QR code (or enter the access code) before recording attendance.',
            ]);
        }

        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        $photoPath = AttendancePhotoStorage::DIRECTORY.$ticket->reference.'-'.Str::uuid().'.jpg';
        try {
            $record = DB::transaction(function () use ($employee, $request, $ticket, $recordAttendance, $resolveDevice, $photos, $photo, $photoPath) {
                $record = $recordAttendance->handle(
                    $employee,
                    $request->attendanceType(),
                    $ticket,
                    $request->locationReading(),
                    fn (): ?Device => $resolveDevice->handle($employee, $request->input('device_id'), $request),
                    $request->ip(),
                    $request->validated('attendance_time'),
                );
                $photos->store($photo, $record, $employee->full_name, $photoPath);

                return $record;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($photoPath);

            throw $exception;
        }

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
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'type' => ['nullable', Rule::enum(AttendanceType::class)],
            'status' => ['nullable', Rule::in(['adjusted', 'correction', 'missing', 'open', 'voided'])],
        ]);
        $records = $employee->attendanceRecords()
            ->with(['workplace', 'timeOut', 'latestCorrectionRequest'])
            ->when($filters['month'] ?? null, function (Builder $query, string $month): void {
                $start = CarbonImmutable::parse($month.'-01');
                $query->where('effective_at', '>=', $start)->where('effective_at', '<', $start->addMonth());
            })
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                if ($status === 'voided') {
                    $query->whereNotNull('voided_at');

                    return;
                }
                $query->notVoided();
                match ($status) {
                    'missing' => $query->withoutTimeOut()->where('effective_at', '<', today()),
                    'adjusted' => $query->where('source', AttendanceSource::Scan)->whereColumn('effective_at', '!=', 'recorded_at'),
                    'correction' => $query->where('source', AttendanceSource::Correction),
                    'open' => $query->whereHas('latestCorrectionRequest', fn (Builder $correction) => $correction
                        ->whereIn('status', [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned])),
                    default => abort(422),
                };
            });

        return Inertia::render('employee/History', [
            'filters' => $filters,
            'records' => AttendanceRecordResource::collection(
                $records->latest('effective_at')->latest('id')->paginate(20)->withQueryString(),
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
            'canDownload' => $request->user()->role === UserRole::Employee,
        ]);
    }

    public function downloadDailyTimeRecord(DailyTimeRecordRequest $request, DailyTimeRecord $report): HttpResponse
    {
        abort_unless($request->user()->role === UserRole::Employee, 403);

        $employee = $this->employee($request);
        [$start, $end] = $request->dateRange();
        $format = $request->validate(['format' => ['nullable', Rule::in(['csv', 'print'])]])['format'] ?? 'csv';

        AuditLog::record('dtr.exported', $employee, newValues: [
            'format' => $format,
            'employee_id' => $employee->id,
            'workplace_id' => null,
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
        ]);

        if ($format === 'print') {
            return $report->printResponse($request, $employee, $start, $end);
        }

        $filename = sprintf('DTR-%s-%s-to-%s.csv', Str::slug($employee->employee_code), $start->toDateString(), $end->toDateString());
        $records = $report->csv($employee->full_name, $report->periodLabel($start, $end), $report->rows($employee, $start, $end));

        return $report->downloadCsv($records, $filename);
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if($employee === null, 403);

        return $employee;
    }
}
