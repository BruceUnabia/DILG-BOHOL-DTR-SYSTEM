<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Workplace;
use App\Services\AuditMessage;
use App\Services\GoogleDrive\DriveArchive;
use App\Services\GoogleDrive\DriveException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceRecordController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'date_basis' => ['nullable', Rule::in(['work', 'recorded'])],
            'exception' => ['nullable', Rule::in(['all', 'duplicate', 'missing_time_out', 'unverified', 'outside'])],
            'search' => ['nullable', 'string', 'max:100'],
            'photo_status' => ['nullable', Rule::in(['has', 'none', 'awaiting_upload', 'uploading', 'failed', 'uploaded', 'recovery', 'drive', 'issues'])],
            'type' => ['nullable', Rule::enum(AttendanceType::class)],
            'geofence_status' => ['nullable', Rule::enum(GeofenceStatus::class)],
            'location_source' => ['nullable', Rule::enum(LocationSource::class)],
            'workplace_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $exception = $filters['exception'] ?? null;
        $records = $this->filteredQuery($filters)
            ->with(['employee.defaultWorkplace:id,name', 'workplace', 'photo'])
            ->when($filters['photo_status'] ?? null, function (Builder $query, string $status): void {
                if ($status === 'none') {
                    $query->whereDoesntHave('photo', fn (Builder $photos) => $photos->captures());

                    return;
                }
                $query->whereHas('photo', function (Builder $photos) use ($status): void {
                    $photos->captures();
                    match ($status) {
                        'has' => null,
                        'issues' => $photos->whereIn('remote_status', ['missing', 'local_missing', 'inaccessible', 'mismatch']),
                        'recovery' => $photos->whereNotNull('verified_at')->whereNull('local_deleted_at'),
                        'drive' => $photos->whereNotNull('local_deleted_at'),
                        'uploaded' => $photos->whereNotNull('verified_at'),
                        default => $photos->where('upload_status', $status),
                    };
                });
            })
            ->when($exception, function (Builder $query, string $exception): void {
                $query->notVoided()->with(['timeOut', 'latestCorrectionRequest'])
                    ->where(function (Builder $query) use ($exception): void {
                        if (in_array($exception, ['all', 'missing_time_out'], true)) {
                            $query->where(fn (Builder $missing) => $missing
                                ->withoutTimeOut()
                                ->where('effective_at', '<', today()));
                        }

                        if ($exception === 'duplicate') {
                            $query->whereExists(AttendanceRecord::query()->from('attendance_records as other')
                                ->selectRaw('1')->whereNull('other.voided_at')
                                ->whereColumn('other.employee_id', 'attendance_records.employee_id')
                                ->whereColumn('other.type', 'attendance_records.type')
                                ->whereColumn('other.effective_at', 'attendance_records.effective_at')
                                ->whereColumn('other.id', '!=', 'attendance_records.id'));

                            return;
                        }

                        if ($exception !== 'missing_time_out') {
                            $query->orWhere(fn (Builder $location) => $location
                                ->where('source', AttendanceSource::Scan)
                                ->whereIn('geofence_status', match ($exception) {
                                    'unverified' => [GeofenceStatus::Unverified],
                                    'outside' => [GeofenceStatus::Outside],
                                    default => [GeofenceStatus::Unverified, GeofenceStatus::Outside],
                                }));
                        }
                    });
            })
            ->latest('recorded_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/attendance/Index', [
            'records' => AttendanceRecordResource::collection($records),
            'filters' => $filters,
            'workplaces' => fn () => $this->workplaces($request)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(AttendanceRecord $attendanceRecord): Response
    {
        $user = request()->user();
        abort_unless($user->canAccessWorkplace($attendanceRecord->workplace_id), 404);
        $attendanceRecord->load(['employee.defaultWorkplace:id,name', 'workplace', 'device', 'accessCode', 'pairedTimeIn', 'timeOut', 'correctionRequests', 'photo']);
        $paired = $attendanceRecord->pairedTimeIn ?? $attendanceRecord->timeOut;

        return Inertia::render('admin/attendance/Show', [
            'record' => AttendanceRecordResource::make($attendanceRecord)->resolve(request()),
            'photoUrl' => $attendanceRecord->photo?->isCapture() ? route('admin.attendance.photo', $attendanceRecord) : null,
            'workplace' => $attendanceRecord->workplace->only(['id', 'name', 'latitude', 'longitude', 'geofence_radius_meters']),
            'device' => $attendanceRecord->device?->only(['platform', 'user_agent', 'device_uuid', 'first_seen_at']),
            'accessCode' => $user->isHumanResources() && $attendanceRecord->accessCode?->expires_at !== null
                ? $attendanceRecord->accessCode->only(['id', 'label'])
                : null,
            'ipAddress' => $attendanceRecord->ip_address,
            'pairedRecord' => $paired && $user->canAccessWorkplace($paired->workplace_id)
                ? ['id' => $paired->id, 'transaction_number' => $paired->transaction_number, 'type_label' => $paired->type->label()]
                : null,
            'auditLogs' => AuditLog::query()
                ->with('user:id,name')
                ->where('auditable_type', $attendanceRecord->getMorphClass())
                ->where('auditable_id', $attendanceRecord->id)
                ->latest('id')
                ->get()
                ->map(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'message' => AuditMessage::describe($log->setRelation('auditable', $attendanceRecord)),
                    'user' => $log->user?->name,
                    'old_values' => $log->old_values,
                    'new_values' => $log->new_values,
                    'created_at' => $log->created_at->toIso8601String(),
                ]),
        ]);
    }

    public function photo(Request $request, AttendanceRecord $attendanceRecord, DriveArchive $archive): StreamedResponse
    {
        abort_unless($request->user()->canAccessWorkplace($attendanceRecord->workplace_id), 404);
        $photo = $attendanceRecord->photo;
        abort_unless($photo?->isCapture(), 404);
        try {
            $bytes = $archive->read($photo);
        } catch (DriveException $error) {
            abort($error->reason === 'missing' ? 404 : 503, 'This photo is unavailable.');
        }
        AuditLog::record('photo.viewed', $attendanceRecord);

        return response()->stream(function () use ($bytes): void {
            echo $bytes;
        }, 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Records with coordinates for the geofence map.
     */
    public function map(Request $request): Response
    {
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'geofence_status' => ['nullable', Rule::enum(GeofenceStatus::class)],
        ]);

        $filters['date_basis'] = 'recorded';
        $filters['date_from'] ??= today()->subDays(6)->toDateString();
        $filters['date_to'] ??= today()->toDateString();

        validator($filters, ['date_to' => ['after_or_equal:date_from']])->validate();

        $records = $this->filteredQuery($filters);
        $totals = (clone $records)->toBase()
            ->selectRaw('geofence_status, COUNT(*) as total, COUNT(CASE WHEN latitude IS NOT NULL AND longitude IS NOT NULL THEN 1 END) as located')
            ->groupBy('geofence_status')->get()->keyBy('geofence_status');

        return Inertia::render('admin/Map', [
            'counts' => [
                'total' => (int) $totals->sum('total'),
                'located' => (int) $totals->sum('located'),
                'within' => (int) ($totals['within']->total ?? 0),
                'outside' => (int) ($totals['outside']->total ?? 0),
                'unverified' => (int) ($totals['unverified']->total ?? 0),
            ],
            'workplaces' => $this->workplaces($request)->orderBy('name')->get(['id', 'name', 'latitude', 'longitude', 'geofence_radius_meters', 'is_active']),
            'records' => AttendanceRecordResource::collection(
                $records->whereNotNull('latitude')->whereNotNull('longitude')
                    ->with(['employee.defaultWorkplace:id,name', 'workplace'])
                    ->latest('recorded_at')
                    ->latest('id')->limit(500)
                    ->get(),
            ),
            'filters' => $filters,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<AttendanceRecord>
     */
    private function filteredQuery(array $filters): Builder
    {
        $dateColumn = ($filters['date_basis'] ?? 'work') === 'recorded' ? 'recorded_at' : 'effective_at';
        $user = request()->user();

        return AttendanceRecord::query()
            ->when($user->isOfficeAdmin(), fn (Builder $query) => $query->where('workplace_id', $user->workplace_id))
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('transaction_number', 'like', "%{$search}%")
                        ->orWhereHas('employee', fn (Builder $employee) => $employee
                            ->where('full_name', 'like', "%{$search}%")
                            ->orWhere('employee_code', 'like', "%{$search}%"));
                });
            })
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
            ->when($filters['geofence_status'] ?? null, fn (Builder $query, string $status) => $query->where('geofence_status', $status))
            ->when($filters['location_source'] ?? null, fn (Builder $query, string $source) => $query->where('location_source', $source))
            ->when($filters['workplace_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('workplace_id', $id))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate($dateColumn, '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate($dateColumn, '<=', $date));
    }

    /** @return Builder<Workplace> */
    private function workplaces(Request $request): Builder
    {
        $user = $request->user();

        return Workplace::query()->when($user->isOfficeAdmin(), fn (Builder $query) => $query->whereKey($user->workplace_id));
    }
}
