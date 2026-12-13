<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        $viewer = $request->user();

        return Inertia::render('admin/employees/Index', [
            'officeAccounts' => User::query()->where('role', '!=', UserRole::Employee)
                ->when($viewer->isOfficeAdmin(), fn ($query) => $query->where('workplace_id', $viewer->workplace_id))
                ->with('workplace:id,name')->orderBy('name')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->label(),
                    'is_active' => $user->is_active,
                    'avatar' => $user->avatarUrl(),
                    'workplace_id' => $user->workplace_id,
                    'workplace' => $user->workplace?->name,
                ]),
            'canManageAccounts' => $viewer->isHumanResources(),
            'canViewAttendance' => $viewer->can('monitor-attendance'),
            'employees' => Employee::query()
                ->when($viewer->isOfficeAdmin(), fn ($query) => $query->where('default_workplace_id', $viewer->workplace_id))
                ->with(['user:id,email,is_active,profile_picture_path', 'defaultWorkplace:id,name'])
                ->when($viewer->can('monitor-attendance'), fn ($query) => $query->withCount('attendanceRecords'))
                ->orderBy('employee_code')
                ->get()
                ->map(fn (Employee $employee) => [
                    'id' => $employee->id,
                    'employee_code' => $employee->employee_code,
                    'full_name' => $employee->full_name,
                    'email' => $employee->user?->email,
                    'position' => $employee->position,
                    'department' => $employee->department,
                    'avatar' => $employee->user?->avatarUrl(),
                    'workplace_id' => $employee->default_workplace_id,
                    'workplace' => $employee->defaultWorkplace?->name,
                    'is_active' => $employee->is_active && ($employee->user->is_active ?? true),
                    'attendance_records_count' => $viewer->can('monitor-attendance') ? $employee->attendance_records_count : null,
                ]),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('admin/employees/Form', [
            'employee' => null,
            'matchingAccount' => $request->session()->get('matchingAccount'),
            'workplaces' => Workplace::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $role = UserRole::from($request->validated('role') ?? UserRole::Employee->value);
        $email = $request->filled('email') ? $request->string('email')->toString() : 'dtr-'.Str::ulid().'@accounts.invalid';
        $email = strtolower($email);

        try {
            DB::transaction(function () use ($request, $role, $email) {
                $user = User::create([
                    'name' => $request->string('full_name')->toString(),
                    'email' => $email,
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
        } catch (UniqueConstraintViolationException $exception) {
            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'An account already uses this email.']);
            }

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Account created. Login: :email', ['email' => $email])]);

        return to_route('admin.employees.index');
    }

    public function reactivate(User $user): RedirectResponse
    {
        abort_if($user->isHumanResources(), 403);

        DB::transaction(function () use ($user): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($account->is_active) {
                return;
            }

            $account->update(['is_active' => true]);
            $account->employee()->update(['is_active' => true]);
            AuditLog::record('user.reactivated', $account, ['is_active' => false], ['is_active' => true]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Existing account reactivated.')]);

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
