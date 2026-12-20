<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountProfileController extends Controller
{
    public function employee(Request $request, Employee $employee): Response
    {
        abort_unless($request->user()->canAccessWorkplace($employee->default_workplace_id), 404);
        $employee->load(['user', 'defaultWorkplace:id,name']);

        return $this->render($request, $employee);
    }

    public function staff(Request $request, User $user): Response
    {
        abort_if($user->role->recordsAttendance() || ! $request->user()->canAccessWorkplace($user->workplace_id), 404);
        $user->load('workplace:id,name');

        return $this->render($request, $user);
    }

    private function render(Request $request, User|Employee $account): Response
    {
        $employee = $account instanceof Employee ? $account : null;
        $user = $account instanceof User ? $account : $account->user;
        $viewer = $request->user();

        return Inertia::render('admin/employees/Show', [
            'profile' => [
                'name' => $account instanceof Employee ? $account->full_name : $account->name,
                'email' => $user?->email,
                'role' => ($user->role ?? UserRole::Employee)->label(),
                'active' => $account->is_active && ($user === null || $user->is_active),
                'employee_code' => $employee?->employee_code,
                'position' => $employee?->position,
                'department' => $employee?->department,
                'workplace' => $account instanceof User ? $account->workplace?->name : $account->defaultWorkplace?->name,
                'picture' => $user?->avatarUrl(),
            ],
            'editUrl' => $viewer->isHumanResources() && $employee !== null ? route('admin.employees.edit', $employee) : null,
            'monitoringUrl' => $viewer->can('hr') && $employee !== null ? route('admin.employee-monitoring.show', $employee) : null,
            'settingsUrl' => $user !== null && $user->id === $viewer->id ? route('profile.edit') : null,
        ]);
    }
}
