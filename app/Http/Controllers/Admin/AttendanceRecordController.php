<?php

namespace App\Http\Controllers\Admin;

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
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(AttendanceType::class)],
            'geofence_status' => ['nullable', Rule::enum(GeofenceStatus::class)],
            'location_source' => ['nullable', Rule::enum(LocationSource::class)],
            'workplace_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $records = $this->filteredQuery($filters)
            ->with(['employee', 'workplace', 'photo'])
            ->latest('recorded_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/attendance/Index', [
            'records' => AttendanceRecordResource::collection($records),
            'filters' => $filters,
            'workplaces' => Workplace::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(AttendanceRecord $attendanceRecord): Response
    {
        $attendanceRecord->load(['employee', 'workplace', 'photo', 'device', 'accessCode', 'pairedTimeIn', 'timeOut', 'correctionRequests']);

        return Inertia::render('admin/attendance/Show', [
            'record' => AttendanceRecordResource::make($attendanceRecord)->resolve(request()),
            'workplace' => $attendanceRecord->workplace->only(['id', 'name', 'latitude', 'longitude', 'geofence_radius_meters']),
            'device' => $attendanceRecord->device?->only(['platform', 'user_agent', 'device_uuid', 'first_seen_at']),
            'accessCode' => $attendanceRecord->accessCode?->only(['id', 'code', 'label']),
            'ipAddress' => $attendanceRecord->ip_address,
            'pairedRecord' => ($paired = $attendanceRecord->pairedTimeIn ?? $attendanceRecord->timeOut)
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
            'workplaces' => Workplace::query()->orderBy('name')->get(['id', 'name', 'latitude', 'longitude', 'geofence_radius_meters', 'is_active']),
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
        return AttendanceRecord::query()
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
}
