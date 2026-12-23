<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use App\Models\Workplace;
use App\Services\AuditMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_if($request->user()->isOfficeAdmin(), 403);
        $hr = $request->user()->isHumanResources();
        $filters = $hr ? $request->validate([
            'actor_role' => ['nullable', Rule::in(['all', ...array_column(UserRole::cases(), 'value')])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'workplace_id' => ['nullable', 'integer', 'exists:workplaces,id'],
            'action' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]) : [];
        if ($hr) {
            $filters['actor_role'] ??= 'all';
        }
        $query = AuditLog::query();
        if ($hr) {
            $query->when($filters['actor_role'] !== 'all', fn (Builder $logs) => $logs->where(fn (Builder $role) => $role
                ->where('actor_role', $filters['actor_role'])
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('actor_role')
                    ->whereHas('user', fn (Builder $user) => $user->where('role', $filters['actor_role'])))))
                ->when($filters['user_id'] ?? null, fn (Builder $logs, int|string $id) => $logs->where('user_id', $id))
                ->when($filters['workplace_id'] ?? null, fn (Builder $logs, int|string $id) => $logs->where(fn (Builder $workplace) => $workplace
                    ->where('workplace_id', $id)
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('actor_role')
                        ->whereHas('user', fn (Builder $user) => $user->where('workplace_id', $id)))))
                ->when($filters['action'] ?? null, fn (Builder $logs, string $action) => $logs->where('action', $action))
                ->when($filters['date_from'] ?? null, fn (Builder $logs, string $from) => $logs->whereDate('created_at', '>=', $from))
                ->when($filters['date_to'] ?? null, fn (Builder $logs, string $to) => $logs->whereDate('created_at', '<=', $to));
        } else {
            $query->whereIn('auditable_type', [AttendanceRecord::class, CorrectionRequest::class, OutsideWorkRecord::class])
                ->where('action', '!=', 'dtr.exported');
        }

        $logs = $query->with('user:id,name')->latest('id')->paginate(50)->withQueryString();
        $employeeSubjects = [AccessCodeRequest::class, AttendanceRecord::class, CorrectionRequest::class, OutsideWorkRecord::class];
        $logs->getCollection()->whereIn('auditable_type', $employeeSubjects)->load('auditable.employee:id,full_name');
        $logs->getCollection()->whereIn('auditable_type', [Employee::class, User::class, Workplace::class])->load('auditable');

        return Inertia::render('admin/AuditLogs', [
            'filters' => $hr ? $filters : null,
            'actors' => $hr ? User::query()->whereIn('id', AuditLog::query()->select('user_id'))->orderBy('name')->get(['id', 'name']) : [],
            'workplaces' => $hr ? Workplace::query()->orderBy('name')->get(['id', 'name']) : [],
            'actions' => $hr ? AuditLog::query()->distinct()->orderBy('action')->pluck('action')->mapWithKeys(fn (string $action) => [$action => AuditMessage::label($action)])->sort() : [],
            'logs' => $logs
                ->through(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'message' => AuditMessage::describe($log),
                    'user' => $log->user?->name,
                    'subject' => $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : null,
                    'old_values' => $log->old_values,
                    'new_values' => $log->new_values,
                    'ip_address' => $log->ip_address,
                    'created_at' => $log->created_at->toIso8601String(),
                ]),
        ]);
    }
}
