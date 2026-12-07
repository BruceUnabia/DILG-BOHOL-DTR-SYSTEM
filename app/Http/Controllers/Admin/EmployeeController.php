<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/employees/Index', [
            'officeAccounts' => User::query()->whereIn('role', [UserRole::Admin, UserRole::ProvincialDirector])
                ->with('workplace:id,name')->orderBy('name')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->label(),
                    'workplace' => $user->workplace?->name,
                ]),
            'employees' => Employee::query()
                ->with(['user:id,email', 'defaultWorkplace:id,name'])
                ->withCount('attendanceRecords')
                ->orderBy('employee_code')
                ->get()
                ->map(fn (Employee $employee) => [
                    'id' => $employee->id,
                    'employee_code' => $employee->employee_code,
                    'full_name' => $employee->full_name,
                    'email' => $employee->user?->email,
                    'position' => $employee->position,
                    'department' => $employee->department,
                    'workplace' => $employee->defaultWorkplace?->name,
                    'is_active' => $employee->is_active,
                    'attendance_records_count' => $employee->attendance_records_count,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/employees/Form', [
            'employee' => null,
            'workplaces' => Workplace::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $role = UserRole::from($request->validated('role') ?? UserRole::Employee->value);
        DB::transaction(function () use ($request, $role) {
            $user = User::create([
                'name' => $request->string('full_name')->toString(),
                'email' => $request->string('email')->toString(),
                'password' => $request->string('password')->toString(),
                'role' => $role,
                'workplace_id' => $role === UserRole::Admin ? $request->integer('default_workplace_id') : null,
                'is_active' => $request->boolean('is_active', true),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            if ($role !== UserRole::Employee) {
                AuditLog::record('user.created', $user, null, ['role' => $role->value, 'workplace_id' => $user->workplace_id]);

                return;
            }

            $employee = Employee::create([
                ...$request->safe()->only(['full_name', 'employee_code', 'position', 'department', 'default_workplace_id']),
                'user_id' => $user->id,
                'is_active' => $request->boolean('is_active', true),
            ]);
            AuditLog::record('employee.created', $employee, null, $employee->only(['employee_code', 'full_name']));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Account created.')]);

        return to_route('admin.employees.index');
    }

    public function edit(Employee $employee): Response
    {
        $employee->load('user:id,email');

        return Inertia::render('admin/employees/Form', [
            'employee' => [
                ...$employee->only(['id', 'employee_code', 'full_name', 'position', 'department', 'default_workplace_id', 'is_active']),
                'email' => $employee->user?->email,
                'face_enrolled' => $employee->face_template !== null,
            ],
            'workplaces' => Workplace::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        DB::transaction(function () use ($request, $employee) {
            $original = $employee->only(['employee_code', 'full_name', 'position', 'department', 'default_workplace_id', 'is_active']);

            $employee->update([
                ...$request->safe()->only(['full_name', 'employee_code', 'position', 'department', 'default_workplace_id']),
                'is_active' => $request->boolean('is_active'),
            ]);

            $employee->user?->fill([
                'name' => $employee->full_name,
                'email' => $request->string('email')->toString(),
                'is_active' => $employee->is_active,
            ]);

            if ($request->filled('password')) {
                $employee->user?->fill(['password' => $request->string('password')->toString()]);
            }

            $employee->user?->save();

            AuditLog::record('employee.updated', $employee, $original, $employee->only(array_keys($original)));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Employee updated.')]);

        return to_route('admin.employees.index');
    }
}
