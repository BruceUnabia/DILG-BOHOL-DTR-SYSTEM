<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceType;
use App\Http\Controllers\Controller;
use App\Models\AccessCodeRequest;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClusterUserController extends Controller
{
    public function index(Request $request): Response
    {
        $head = $request->user();
        $search = $request->string('search')->trim()->toString();
        $today = today();
        $users = Employee::query()->withinReviewAssignment($head)
            ->select(['id', 'user_id', 'full_name', 'employee_code', 'position', 'department', 'is_active'])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('full_name', "%{$search}%")->orWhereLike('employee_code', "%{$search}%")))
            ->addSelect(['ticket_id' => AccessCodeRequest::query()->select('id')
                ->whereColumn('employee_id', 'employees.id')
                ->whereColumn('user_id', 'employees.user_id')
                ->whereColumn('workplace_id', 'employees.default_workplace_id')
                ->latest('id')->limit(1)])
            ->with(['user:id,email,is_active,profile_picture_path', 'attendanceRecords' => fn ($records) => $records
                ->select('id', 'employee_id', 'effective_at', 'type')->notVoided()
                ->where('workplace_id', $head->workplace_id)
                ->where('effective_at', '>=', $today)->where('effective_at', '<', $today->copy()->addDay())
                ->orderBy('effective_at')->orderBy('id')])
            ->orderBy('full_name')->orderBy('id')->paginate(15)->withQueryString();

        $tickets = AccessCodeRequest::query()->with('accessCode:id,revoked_at,use_count,expires_at')
            ->whereKey($users->getCollection()->pluck('ticket_id')->filter()->all())
            ->get(['id', 'employee_id', 'status', 'access_code_id'])->keyBy('employee_id');
        $workplace = $head->workplace;

        return Inertia::render('admin/Users', [
            'workplace' => $workplace->name,
            'search' => $search,
            'users' => $users->through(function (Employee $employee) use ($tickets) {
                $ticket = $tickets->get($employee->id);
                $punches = $employee->attendanceRecords;

                return [
                    'id' => $employee->id,
                    'name' => $employee->full_name,
                    'employeeCode' => $employee->employee_code,
                    'position' => $employee->position,
                    'department' => $employee->department,
                    'email' => $employee->user?->email,
                    'avatar' => $employee->user?->avatarUrl(),
                    'active' => $employee->is_active && $employee->user?->is_active,
                    'timeIn' => $punches->firstWhere('type', AttendanceType::TimeIn)?->effective_at->format('g:i A'),
                    'timeOut' => $punches->where('type', AttendanceType::TimeOut)->last()?->effective_at->format('g:i A'),
                    'status' => $ticket?->displayStatus(),
                ];
            }),
        ]);
    }
}
