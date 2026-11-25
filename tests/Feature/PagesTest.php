<?php

use App\Models\AccessCode;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('administrators are sent from /dashboard to the admin dashboard', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('admin.dashboard'));
});

test('employees see their attendance dashboard with today\'s state', function () {
    $employee = employeeAt();
    $timeIn = AttendanceRecord::factory()->create(['employee_id' => $employee->id, 'workplace_id' => $employee->default_workplace_id]);

    $this->actingAs($employee->user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('employee/Dashboard')
            ->where('employee.employee_code', $employee->employee_code)
            ->where('openTimeIn.id', $timeIn->id)
            ->where('todayTimeIn.transaction_number', $timeIn->transaction_number)
            ->where('todayTimeOut', null)
            ->has('recent', 1)
            ->where('scannedCode', null));
});

test('opening the QR link passes the scanned code to the dashboard', function () {
    $employee = employeeAt();

    $this->actingAs($employee->user)
        ->get(route('attendance.scan', ['c' => 'abc123']))
        ->assertInertia(fn (Assert $page) => $page->component('employee/Dashboard')->where('scannedCode', 'abc123'));
});

test('employee pages render', function (string $routeName, string $component) {
    $employee = employeeAt();

    $this->actingAs($employee->user)
        ->get(route($routeName))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    ['attendance.history', 'employee/History'],
    ['outside-work.index', 'employee/OutsideWork'],
    ['corrections.index', 'employee/Corrections'],
]);

dataset('admin pages', [
    'dashboard' => ['admin.dashboard', [], 'admin/Dashboard'],
    'attendance' => ['admin.attendance.index', [], 'admin/attendance/Index'],
    'map' => ['admin.map', [], 'admin/Map'],
    'photos' => ['admin.photos.index', [], 'admin/photos/Index'],
    'access codes' => ['admin.access-codes.index', [], 'admin/access-codes/Index'],
    'workplaces' => ['admin.workplaces.index', [], 'admin/workplaces/Index'],
    'new workplace' => ['admin.workplaces.create', [], 'admin/workplaces/Form'],
    'employees' => ['admin.employees.index', [], 'admin/employees/Index'],
    'new employee' => ['admin.employees.create', [], 'admin/employees/Form'],
    'google drive' => ['admin.google-drive.show', [], 'admin/GoogleDrive'],
    'outside work' => ['admin.outside-work.index', [], 'admin/OutsideWork'],
    'corrections' => ['admin.corrections.index', [], 'admin/Corrections'],
    'audit log' => ['admin.audit-logs.index', [], 'admin/AuditLogs'],
]);

test('admin pages render for administrators', function (string $routeName, array $parameters, string $component) {
    AttendancePhoto::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route($routeName, $parameters))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with('admin pages');

test('admin pages are forbidden to employees', function (string $routeName, array $parameters) {
    $employee = employeeAt();

    $this->actingAs($employee->user)
        ->get(route($routeName, $parameters))
        ->assertForbidden();
})->with('admin pages');

test('the attendance detail page shows the record and its photo', function () {
    $photo = AttendancePhoto::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.attendance.show', $photo->attendance_record_id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/Show')
            ->where('record.id', $photo->attendance_record_id)
            ->where('record.photo.id', $photo->id));
});

test('the access code page shows a QR code only while the code is active', function () {
    $admin = User::factory()->admin()->create();
    $active = AccessCode::factory()->create();
    $expired = AccessCode::factory()->expired()->create();

    $this->actingAs($admin)
        ->get(route('admin.access-codes.show', $active))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/access-codes/Show')
            ->where('qrPayload', route('attendance.scan', ['c' => $active->token]))
            ->where('qrSvg', fn (string $svg) => str_contains($svg, '<svg')));

    $this->actingAs($admin)
        ->get(route('admin.access-codes.show', $expired))
        ->assertInertia(fn (Assert $page) => $page->where('qrSvg', null));
});
