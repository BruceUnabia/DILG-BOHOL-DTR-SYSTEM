<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CorrectionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\DailyTimeRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AccessCodeRequest;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\Workplace;
use App\Services\Attendance\EmployeeMonitoring;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeMonitoringController extends Controller
{
    public function __construct(private EmployeeMonitoring $report) {}

    public function index(DailyTimeRecordRequest $request): Response
    {
        [$filters, $start, $endExclusive] = $this->filters($request);
        $employees = $this->report->totals($start, $endExclusive)->with('defaultWorkplace:id,name')
            ->when($filters['workplace_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('default_workplace_id', $id))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query
                ->where(fn (Builder $match) => $match->where('full_name', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%")))
            ->orderBy($filters['sort'], $filters['direction'])->orderBy('employees.id')
            ->paginate(20)->withQueryString()
            ->through(fn (Employee $employee) => [
                'id' => $employee->id, 'name' => $employee->full_name, 'code' => $employee->employee_code,
                'workplace' => $employee->defaultWorkplace?->name, 'active' => $employee->is_active,
                'counts' => $this->counts($employee),
            ]);

        return Inertia::render('admin/EmployeeMonitoring', [
            'filters' => $filters,
            'employees' => $employees,
            'workplaces' => Workplace::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(DailyTimeRecordRequest $request, Employee $employee): Response
    {
        [$filters, $start, $endExclusive] = $this->filters($request);
        $view = $request->validate([
            'view' => ['nullable', Rule::in(['overview', 'issued', 'used', 'unused', 'pending', 'outside', 'unverified', 'corrections'])],
        ])['view'] ?? 'overview';
        $previous = isset($filters['date_from'])
            ? $start->subDays((int) $start->diffInDays($endExclusive))
            : $start->subMonth();

        return Inertia::render('admin/EmployeeMonitoringDetail', [
            'filters' => $filters,
            'view' => $view,
            'employee' => [
                'id' => $employee->id, 'name' => $employee->full_name, 'code' => $employee->employee_code,
                'workplace' => $employee->defaultWorkplace?->name, 'active' => $employee->is_active,
                'position' => $employee->position,
            ],
            'periodEnd' => $endExclusive->subDay()->toDateString(),
            'previousLabel' => isset($filters['date_from'])
                ? $previous->format('M j, Y').' – '.$start->subDay()->format('M j, Y')
                : $previous->format('F Y'),
            'counts' => $this->counts($this->report->totals($start, $endExclusive, $employee->id)->firstOrFail()),
            'previous' => $view === 'overview' ? $this->counts($this->report->totals($previous, $start, $employee->id)->firstOrFail()) : null,
            'codes' => in_array($view, ['issued', 'used', 'unused', 'pending'], true)
                ? $this->report->codes($start, $endExclusive, $employee, $view)->paginate(15, ['*'], 'detail_page')->withQueryString()
                    ->through(fn (AccessCodeRequest $ticket) => [
                        'id' => $ticket->id, 'reason' => $ticket->reason, 'workplace' => $ticket->workplace->name,
                        'requested' => $ticket->created_at->toIso8601String(), 'issued' => $ticket->reviewed_at?->toIso8601String(),
                        'reviewer' => $ticket->reviewer?->name, 'status' => $ticket->displayStatus(),
                        'used' => $ticket->accessCode?->last_used_at?->toIso8601String(),
                        'expires' => $ticket->accessCode?->expires_at?->toIso8601String(),
                        'punch' => $ticket->getAttribute('punch_id'),
                        'code_id' => $ticket->accessCode?->id,
                    ]) : null,
            'locations' => in_array($view, ['outside', 'unverified'], true)
                ? AttendanceRecordResource::collection($this->report->exceptions($start, $endExclusive, $employee, $view)
                    ->paginate(15, ['*'], 'detail_page')->withQueryString()) : null,
            'corrections' => $view === 'corrections'
                ? $this->report->corrections($start, $endExclusive, $employee)->paginate(15, ['*'], 'detail_page')->withQueryString()
                    ->through(fn (CorrectionRequest $item) => [
                        'id' => $item->id, 'type' => $item->type->label(), 'reason' => $item->reason,
                        'original' => $item->original_values['effective_at'] ?? $item->attendanceRecord?->recorded_at->toIso8601String(),
                        'corrected' => $item->proposed_time?->toIso8601String(),
                        'end' => $item->proposed_end_time?->toIso8601String(),
                        'voided' => $item->type === CorrectionType::DuplicateAttendance,
                        'record' => $item->resulting_attendance_record_id ?? $item->attendance_record_id,
                        'approved' => $item->reviewed_at?->toIso8601String(), 'reviewer' => $item->reviewer?->name,
                    ]) : null,
        ]);
    }

    /** @return array<string,int> */
    private function counts(Employee $row): array
    {
        return array_map(static fn (mixed $total): int => (int) $total, $row->only(EmployeeMonitoring::METRICS));
    }

    /** @return array{array<string,mixed>,CarbonImmutable,CarbonImmutable} */
    private function filters(DailyTimeRecordRequest $request): array
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'search' => ['nullable', 'string', 'max:100'],
            'workplace_id' => ['nullable', 'integer', 'exists:workplaces,id'],
            'sort' => ['nullable', Rule::in(['full_name', ...EmployeeMonitoring::METRICS])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $filters['month'] ??= today()->format('Y-m');
        $filters['sort'] ??= 'full_name';
        $filters['direction'] ??= 'asc';

        if ($request->filled('date_from')) {
            [$start, $end] = $request->dateRange();
            $filters['date_from'] = $start->toDateString();
            $filters['date_to'] = $end->toDateString();
            $filters['month'] = $start->format('Y-m');

            return [$filters, $start, $end->addDay()];
        }

        $start = CarbonImmutable::parse($filters['month'].'-01');

        return [$filters, $start, $start->addMonth()];
    }
}
