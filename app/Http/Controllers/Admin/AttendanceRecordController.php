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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceRecordController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'exception' => ['nullable', Rule::in(['all', 'missing_time_out', 'unverified', 'outside'])],
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(AttendanceType::class)],
            'geofence_status' => ['nullable', Rule::enum(GeofenceStatus::class)],
            'location_source' => ['nullable', Rule::enum(LocationSource::class)],
            'workplace_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $exception = $filters['exception'] ?? null;
        $records = $this->filteredQuery($filters)
            ->with(['employee', 'workplace'])
            ->when($exception, function (Builder $query, string $exception): void {
                $query->notVoided()->with(['timeOut', 'latestCorrectionRequest'])
                    ->where(function (Builder $query) use ($exception): void {
                        if (in_array($exception, ['all', 'missing_time_out'], true)) {
                            $query->where(fn (Builder $missing) => $missing
                                ->withoutTimeOut()
                                ->where('recorded_at', '<', today()));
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
            'workplaces' => $this->workplaces($request)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(AttendanceRecord $attendanceRecord): Response
    {
        $user = request()->user();
        abort_unless($user->canAccessWorkplace($attendanceRecord->workplace_id), 404);
        $attendanceRecord->load(['employee', 'workplace', 'device', 'accessCode', 'pairedTimeIn', 'timeOut', 'correctionRequests']);
        $paired = $attendanceRecord->pairedTimeIn ?? $attendanceRecord->timeOut;

        return Inertia::render('admin/attendance/Show', [
            'record' => AttendanceRecordResource::make($attendanceRecord)->resolve(request()),
            'workplace' => $attendanceRecord->workplace->only(['id', 'name', 'latitude', 'longitude', 'geofence_radius_meters']),
            'device' => $attendanceRecord->device?->only(['platform', 'user_agent', 'device_uuid', 'first_seen_at']),
            'accessCode' => $user->isHumanResources() && $attendanceRecord->accessCode?->expires_at !== null
                ? $attendanceRecord->accessCode->only(['id', 'code', 'label'])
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
                    'user' => $log->user?->name,
                    'old_values' => $log->old_values,
                    'new_values' => $log->new_values,
                    'created_at' => $log->created_at->toIso8601String(),
                ]),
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

        $filters['date_from'] ??= today()->subDays(6)->toDateString();
        $filters['date_to'] ??= today()->toDateString();

        return Inertia::render('admin/Map', [
            'workplaces' => $this->workplaces($request)->orderBy('name')->get(['id', 'name', 'latitude', 'longitude', 'geofence_radius_meters', 'is_active']),
            'records' => AttendanceRecordResource::collection(
                $this->filteredQuery($filters)
                    ->whereNotNull('latitude')
                    ->with(['employee', 'workplace'])
                    ->latest('recorded_at')
                    ->limit(500)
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
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('recorded_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('recorded_at', '<=', $date));
    }

    /** @return Builder<Workplace> */
    private function workplaces(Request $request): Builder
    {
        $user = $request->user();

        return Workplace::query()->when($user->isOfficeAdmin(), fn (Builder $query) => $query->whereKey($user->workplace_id));
    }
}
