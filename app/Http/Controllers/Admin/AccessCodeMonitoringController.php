<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LocationSource;
use App\Http\Controllers\Controller;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use App\Services\Attendance\AccessCodeMonitoring;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccessCodeMonitoringController extends Controller
{
    public function __construct(private AccessCodeMonitoring $monitoring) {}

    public function index(Request $request): Response
    {
        return $this->render($request);
    }

    public function show(Request $request, AccessCodeRequest $accessRequest): Response
    {
        $accessRequest->load(['accessCode', 'employee.user:id,profile_picture_path', 'reviewer:id,name', 'workplace:id,name']);
        $code = $accessRequest->accessCode;
        abort_if($code?->permanent_workplace_id !== null, 404);
        $record = $code ? AttendanceRecord::query()->notVoided()->with('photo')
            ->where('employee_id', $accessRequest->employee_id)->where('access_code_id', $code->id)->oldest('id')->first() : null;
        $status = $accessRequest->displayStatus();

        return $this->render($request, [
            'id' => $accessRequest->id, 'employee_id' => $accessRequest->employee_id,
            'full_name' => $accessRequest->employee->full_name, 'employee_code' => $accessRequest->employee->employee_code,
            'avatar' => $accessRequest->requesterAvatar(), 'workplace' => $accessRequest->workplace->name,
            'code_status' => $status === 'approved' ? 'active' : $status,
            'created_at' => $accessRequest->created_at->toIso8601String(),
            'reviewer' => $accessRequest->reviewer?->name, 'reviewed_at' => $accessRequest->reviewed_at?->toIso8601String(),
            'expires_at' => $code?->expires_at?->toIso8601String(), 'used_at' => $code?->last_used_at?->toIso8601String(),
            'revoked_at' => $code?->revoked_at?->toIso8601String(),
            ...($request->user()->can('hr') ? ['reason' => $accessRequest->reason, 'notes' => $accessRequest->review_notes] : []),
            'attendance' => $record ? [
                'id' => $record->id, 'transaction' => $record->transaction_number, 'type' => $record->type->label(),
                'time' => $record->effective_at->toIso8601String(), 'geofence' => $record->geofence_status->value,
                'simulated' => $record->location_source === LocationSource::Simulated,
                'has_photo' => $record->photo?->isCapture() ?? false,
            ] : null,
        ]);
    }

    /** @param array<string,mixed>|null $detail */
    private function render(Request $request, ?array $detail = null): Response
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(['history', 'employees', 'workplaces'])]])['tab'] ?? 'history';
        $sorts = match ($tab) {
            'employees' => ['full_name', 'total', ...AccessCodeMonitoring::STATUSES],
            'workplaces' => ['workplace', 'total', 'requesters', ...AccessCodeMonitoring::STATUSES],
            default => ['created_at', 'full_name', 'workplace', 'code_status', 'reviewer'],
        };
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'workplace_id' => ['nullable', 'integer', 'exists:workplaces,id'],
            'reviewer_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', Rule::in(AccessCodeMonitoring::STATUSES)],
            'outcome' => ['nullable', Rule::in(['recorded', 'no_punch', 'unused'])],
            'date_from' => ['nullable', 'required_with:date_to', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_with:date_from', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sort' => ['nullable', Rule::in($sorts)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $filters['tab'] = $tab;
        $filters['sort'] ??= $sorts[0];
        $filters['direction'] ??= $tab === 'history' ? 'desc' : 'asc';
        $filters['date_from'] ??= today()->startOfMonth()->toDateString();
        $filters['date_to'] ??= today()->endOfMonth()->toDateString();
        $query = $this->monitoring->requests($filters);

        return Inertia::render('admin/AccessCodeMonitoring', [
            'filters' => $filters, 'detail' => $detail,
            'summary' => fn () => $this->monitoring->counts(clone $query)->first(),
            'statusTotals' => fn () => isset($filters['status'])
                ? $this->monitoring->counts($this->monitoring->requests([...$filters, 'status' => null]))->first()
                : null,
            'results' => fn () => $this->monitoring->results(clone $query, $filters),
            'periods' => [
                ['label' => 'Today', 'from' => today()->toDateString(), 'to' => today()->toDateString()],
                ['label' => 'This week', 'from' => today()->startOfWeek()->toDateString(), 'to' => today()->endOfWeek()->toDateString()],
                ['label' => 'This month', 'from' => today()->startOfMonth()->toDateString(), 'to' => today()->endOfMonth()->toDateString()],
                ['label' => 'Last month', 'from' => today()->startOfMonth()->subMonth()->toDateString(), 'to' => today()->startOfMonth()->subDay()->toDateString()],
            ],
            'employees' => fn () => Employee::query()->orderBy('full_name')->get(['id', 'full_name', 'employee_code']),
            'workplaces' => fn () => Workplace::query()->orderBy('name')->get(['id', 'name']),
            'reviewers' => fn () => User::query()->whereIn('id', AccessCodeRequest::query()->select('reviewed_by'))->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
