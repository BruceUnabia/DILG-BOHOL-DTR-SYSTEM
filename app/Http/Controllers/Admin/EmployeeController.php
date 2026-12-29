<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Database\Eloquent\Builder;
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

        $filters = $request->validate([
            'tab' => ['nullable', 'in:staff,employees'],
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:active,inactive'],
            'workplace' => ['nullable', 'regex:/^(unassigned|[0-9]+)$/'],
            'sort' => ['nullable', 'in:name,name-desc,detail,workplace'],
        ]);
        $staff = User::query()->whereNotIn('role', [UserRole::Employee, UserRole::FieldOfficer, UserRole::ProgramCoordinator])
            ->when($viewer->isOfficeAdmin(), fn (Builder $query) => $query->where('workplace_id', $viewer->workplace_id));
        $employees = Employee::query()
            ->when($viewer->isOfficeAdmin(), fn (Builder $query) => $query->where('default_workplace_id', $viewer->workplace_id));
        $counts = ['staff' => $staff->count(), 'employees' => $employees->count()];
        $roles = (clone $staff)->distinct()->pluck('role')->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])->sort();
        $filters['tab'] ??= $counts['staff'] ? 'staff' : 'employees';
        $isStaff = $filters['tab'] === 'staff';
        $name = $isStaff ? 'users.name' : 'employees.full_name';
        $site = $isStaff ? 'users.workplace_id' : 'employees.default_workplace_id';
        $query = $isStaff ? $staff->select('users.*')->with('workplace:id,name')
            : $employees->select('employees.*')->leftJoin('users', 'users.id', '=', 'employees.user_id')
                ->with(['user:id,email,role,is_active,profile_picture_path', 'defaultWorkplace:id,name'])
                ->when($viewer->can('monitor-attendance'), fn (Builder $query) => $query->withCount('attendanceRecords'));
        $query->leftJoin('workplaces', 'workplaces.id', '=', $site);
        $search = $filters['search'] ?? '';
        if ($search !== '') {
            $matchingRoles = collect(UserRole::cases())->filter(fn (UserRole $role): bool => Str::contains($role->label(), $search, true))->values()->all();
            $fields = [$name, 'users.email', 'workplaces.name'];
            if (! $isStaff) {
                array_push($fields, 'employees.employee_code', 'employees.position', 'employees.department');
            }
            $query->where(function (Builder $match) use ($fields, $matchingRoles, $search): void {
                foreach ($fields as $field) {
                    $match->orWhereLike($field, "%{$search}%");
                }
                $match->orWhereIn('users.role', $matchingRoles);
            });
        }
        if ($isStaff && isset($filters['role'])) {
            $query->where('users.role', $roles->search($filters['role'], true) ?: 'unknown');
        }
        if ($office = $filters['workplace'] ?? null) {
            $query->where($site, $office === 'unassigned' ? null : $office);
        }
        if (isset($filters['status'])) {
            $active = $filters['status'] === 'active';
            if ($isStaff) {
                $query->where('users.is_active', $active);
            } else {
                $query->whereRaw('(employees.is_active AND COALESCE(users.is_active, 1)) = ?', [(int) $active]);
            }
        }
        $sort = $filters['sort'] ?? 'name';
        if ($sort === 'workplace') {
            $query->orderByRaw('workplaces.name IS NULL')->orderBy('workplaces.name');
        } elseif ($sort === 'detail') {
            $order = collect(UserRole::cases())->sortBy(fn (UserRole $role): string => $role->label())->values();
            $query->orderByRaw('CASE users.role '.$order->map(fn (UserRole $role, int $i): string => "WHEN ? THEN {$i}")->implode(' ').' END', $order->pluck('value')->all());
            if (! $isStaff) {
                $query->orderBy('employees.position');
            }
        }
        $page = $query->orderBy($name, $sort === 'name-desc' ? 'desc' : 'asc')->orderBy($isStaff ? 'users.id' : 'employees.id')->paginate(25)->withQueryString();
        $items = $page->getCollection();

        return Inertia::render('admin/employees/Index', [
            'filters' => $filters,
            'counts' => $counts,
            'roles' => $roles->values(),
            'workplaces' => Workplace::query()->when($viewer->isOfficeAdmin(), fn (Builder $query) => $query->whereKey($viewer->workplace_id))->orderBy('name')->get(['id', 'name']),
            'pagination' => ['links' => $page->linkCollection(), 'from' => $page->firstItem(), 'to' => $page->lastItem(), 'total' => $page->total()],
            'officeAccounts' => $isStaff ? $items->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->label(),
                'is_active' => $user->is_active,
                'avatar' => $user->avatarUrl(),
                'workplace_id' => $user->workplace_id,
                'workplace' => $user->workplace?->name,
            ]) : [],
            'canManageAccounts' => $viewer->isHumanResources(),
            'canViewAttendance' => $viewer->can('monitor-attendance'),
            'employees' => ! $isStaff ? $items->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'email' => $employee->user?->email,
                'position' => $employee->position,
                'role' => $employee->attendanceRole()->label(),
                'department' => $employee->department,
                'avatar' => $employee->user?->avatarUrl(),
                'workplace_id' => $employee->default_workplace_id,
                'workplace' => $employee->defaultWorkplace?->name,
                'is_active' => $employee->is_active && ($employee->user->is_active ?? true),
                'attendance_records_count' => $viewer->can('monitor-attendance') ? $employee->attendance_records_count : null,
            ]) : [],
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
                    'workplace_id' => in_array($role, [UserRole::Admin, UserRole::ClusterHead], true) ? $request->integer('default_workplace_id') : null,
                    'is_active' => $request->boolean('is_active', true),
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();

                if (! $role->recordsAttendance()) {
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
        $employee->load('user:id,email,role');

        return Inertia::render('admin/employees/Form', [
            'employee' => [
                ...$employee->only(['id', 'employee_code', 'full_name', 'position', 'department', 'default_workplace_id', 'is_active']),
                'email' => $employee->user?->email,
                'role' => $employee->attendanceRole()->value,
            ],
            'workplaces' => Workplace::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        DB::transaction(function () use ($request, $employee) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $original = $employee->only(['employee_code', 'full_name', 'position', 'department', 'default_workplace_id', 'is_active']);
            $originalRole = $employee->attendanceRole();
            $role = UserRole::from($request->validated('role') ?? $originalRole->value);

            $employee->update([
                ...$request->safe()->only(['full_name', 'employee_code', 'position', 'department', 'default_workplace_id']),
                'is_active' => $request->boolean('is_active'),
            ]);

            $account = $employee->user;
            $account?->fill([
                'name' => $employee->full_name,
                'email' => $request->string('email')->toString(),
                'is_active' => $employee->is_active,
                'role' => $role,
            ]);

            if ($request->filled('password')) {
                $account?->fill(['password' => $request->string('password')->toString()]);
            }

            if ($account?->isDirty(['password', 'email'])) {
                $account->setRememberToken(null);
            }
            $account?->save();

            if ($role !== $originalRole || $employee->default_workplace_id !== $original['default_workplace_id']) {
                foreach ([$employee->outsideWorkRecords(), $employee->correctionRequests()] as $requests) {
                    $requests->whereIn('status', [RequestStatus::Endorsed, RequestStatus::Returned])->update([
                        'status' => RequestStatus::Pending,
                        'endorsed_by' => null,
                        'endorsed_at' => null,
                        'endorsement_notes' => null,
                        'reviewed_by' => null,
                        'reviewed_at' => null,
                        'review_notes' => null,
                    ]);
                }
            }

            AuditLog::record('employee.updated', $employee, $original + ['role' => $originalRole->value], $employee->only(array_keys($original)) + ['role' => $role->value]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Employee updated.')]);

        return to_route('admin.employees.index');
    }
}
