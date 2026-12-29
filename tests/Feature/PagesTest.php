<?php

use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\CorrectionRequest;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use App\Models\Workplace;
use Inertia\Testing\AssertableInertia as Assert;

test('administrators are sent from /dashboard to the admin dashboard', function () {
    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('admin.dashboard'));
});

test('the HR briefing uses the server date for daily flags and keeps older activity visible', function () {
    $this->travelTo(now()->setTime(0, 5));
    $employee = employeeAt();
    $records = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace);
    $records->create(['recorded_at' => now()->subMinutes(10), 'geofence_status' => GeofenceStatus::Outside]);
    $latest = $records->create(['geofence_status' => GeofenceStatus::Unverified]);
    $newOffice = Workplace::factory()->create();
    $employee->update(['default_workplace_id' => $newOffice->id]);

    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serverTime', now()->toIso8601String())
            ->where('stats.outsideToday', 0)
            ->where('stats.unverifiedToday', 1)
            ->has('recentRecords.data', 2)
            ->where('recentRecords.data.0.id', $latest->id)
            ->where('recentRecords.data.0.employee.assigned_office', $newOffice->name)
            ->where('recentRecords.data.0.workplace.name', $latest->workplace->name)
            ->where('recentRecords.data.0.employee.full_name', $employee->full_name));
});

test('HR creates office admins and provincial directors with their respective access', function () {
    $office = Workplace::factory()->create();
    $employee = employeeAt($office);
    $otherOfficeEmployee = employeeAt();
    $hr = User::factory()->humanResources()->create();
    $account = [
        'full_name' => 'Office reviewer',
        'email' => 'office-reviewer@example.test',
        'password' => 'long-test-password',
        'role' => 'admin',
        'default_workplace_id' => $office->id,
    ];

    $this->actingAs($employee->user)->post(route('admin.employees.store'), $account)->assertForbidden();
    $this->actingAs($hr)->post(route('admin.employees.store'), $account)->assertRedirect(route('admin.employees.index'));
    $this->post(route('admin.employees.store'), [
        ...$account, 'role' => 'pd', 'email' => 'provincial-director@example.test', 'default_workplace_id' => null,
    ])->assertRedirect(route('admin.employees.index'));

    $admin = User::where('email', $account['email'])->sole();
    $director = User::where('role', UserRole::ProvincialDirector)->sole();
    $record = AttendanceRecord::factory()->create([
        'employee_id' => $otherOfficeEmployee->id, 'workplace_id' => $otherOfficeEmployee->default_workplace_id,
    ]);

    expect($admin)->role->toBe(UserRole::Admin)->workplace_id->toBe($office->id);
    $this->actingAs($admin)->get(route('admin.workplaces.create'))->assertForbidden();
    $this->get(route('dashboard'))->assertRedirect(route('admin.outside-work.index'));
    $this->get(route('admin.dashboard'))->assertForbidden();
    $this->get(route('admin.attendance.index'))->assertForbidden();
    $this->get(route('admin.attendance.show', $record))->assertForbidden();
    $this->get(route('admin.map'))->assertForbidden();
    $this->get(route('admin.audit-logs.index'))->assertForbidden();
    $this->actingAs($director)->get(route('admin.attendance.show', $record))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('record.geofence_status', 'within')->where('record.distance_meters', 0));
    $this->get(route('admin.map'))->assertOk();
    $this->get(route('admin.audit-logs.index'))->assertOk();
    $this->post(route('admin.employees.store'), $account)->assertForbidden();
});

test('employees see their attendance dashboard with today\'s state', function () {
    $employee = employeeAt();
    $this->travelTo(today()->setTime(8, 2));
    $timeIn = AttendanceRecord::factory()->create(['employee_id' => $employee->id, 'workplace_id' => $employee->default_workplace_id]);

    $this->actingAs($employee->user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('employee/Dashboard')
            ->where('employee.employee_code', $employee->employee_code)
            ->where('openTimeIn.id', $timeIn->id)
            ->where('todayAttendance', [
                'morning' => ['timeIn' => '8:02 AM', 'timeOut' => null],
                'afternoon' => ['timeIn' => null, 'timeOut' => null],
            ])
            ->has('recent', 1)
            ->missing('recent.0.distance_meters')
            ->missing('openTimeIn.geofence_status')
            ->missing('simulator')
            ->where('scannedCode', null));
});

test('employee home shows empty slots when there is no attendance for the day', function () {
    $employee = employeeAt();

    $this->actingAs($employee->user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('openTimeIn', null)
            ->where('todayAttendance', [
                'morning' => ['timeIn' => null, 'timeOut' => null],
                'afternoon' => ['timeIn' => null, 'timeOut' => null],
            ]));
});

test('employee home keeps the daily time record layout for a continuous workday', function () {
    $this->travelTo(today()->setTime(18, 0));
    $employee = employeeAt();
    $timeIn = AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'recorded_at' => today()->setTime(8, 2),
        'effective_at' => today()->setTime(8, 2),
    ]);
    AttendanceRecord::factory()->timeOutFor($timeIn)->create([
        'recorded_at' => today()->setTime(17, 5),
        'effective_at' => today()->setTime(17, 5),
    ]);

    $this->actingAs($employee->user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('todayAttendance', [
            'morning' => ['timeIn' => '8:02 AM', 'timeOut' => null],
            'afternoon' => ['timeIn' => null, 'timeOut' => '5:05 PM'],
        ]));
});

test('employee home refreshes both shifts with effective times and omits voided punches', function () {
    $this->travelTo(today()->setTime(18, 0));
    $employee = employeeAt();
    $records = AttendanceRecord::factory()->state([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
    ]);
    $morningIn = $records->create([
        'recorded_at' => today()->setTime(8, 35),
        'effective_at' => today()->setTime(8, 2),
    ]);
    $records->timeOutFor($morningIn)->create([
        'recorded_at' => today()->setTime(12, 1),
        'effective_at' => today()->setTime(12, 1),
    ]);
    $voided = $records->create([
        'recorded_at' => today()->setTime(13, 0),
        'effective_at' => today()->setTime(13, 0),
    ]);
    $voided->forceFill(['voided_at' => now()])->save();
    $afternoonIn = $records->create([
        'recorded_at' => today()->setTime(13, 5),
        'effective_at' => today()->setTime(13, 5),
    ]);

    $this->actingAs($employee->user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('openTimeIn.id', $afternoonIn->id)
            ->where('todayAttendance', [
                'morning' => ['timeIn' => '8:02 AM', 'timeOut' => '12:01 PM'],
                'afternoon' => ['timeIn' => '1:05 PM', 'timeOut' => null],
            ])
            ->reloadOnly(['openTimeIn', 'todayAttendance', 'recent'], function (Assert $refresh) use ($afternoonIn): void {
                $refresh->where('openTimeIn.id', $afternoonIn->id)
                    ->where('todayAttendance.afternoon.timeOut', null);
            }));

    AttendanceRecord::factory()->timeOutFor($afternoonIn)->create([
        'recorded_at' => today()->setTime(17, 5),
        'effective_at' => today()->setTime(17, 5),
    ]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('openTimeIn', null)
        ->where('todayAttendance', [
            'morning' => ['timeIn' => '8:02 AM', 'timeOut' => '12:01 PM'],
            'afternoon' => ['timeIn' => '1:05 PM', 'timeOut' => '5:05 PM'],
        ]));
});

test('employee history and requests hide monitoring and internal reviews from historical records', function () {
    $employee = employeeAt();
    $record = AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'geofence_status' => GeofenceStatus::Outside,
        'location_source' => LocationSource::Simulated,
        'distance_meters' => 445,
    ]);
    CorrectionRequest::factory()->create([
        'employee_id' => $employee->id,
        'attendance_record_id' => $record->id,
        'original_values' => ['geofence_status' => 'outside', 'latitude' => 9.6516, 'transaction_number' => $record->transaction_number],
        'review_notes' => 'Internal correction note',
        'endorsement_notes' => 'Internal endorsement note',
    ]);
    OutsideWorkRecord::factory()->create(['employee_id' => $employee->id, 'review_notes' => 'Internal Official Business note']);

    $this->actingAs($employee->user)->get(route('attendance.history'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.workplace.name', $employee->defaultWorkplace->name)
            ->missing('records.data.0.geofence_status')
            ->missing('records.data.0.distance_meters')
            ->missing('records.data.0.is_simulated')
            ->missing('records.data.0.photo'));
    $this->get(route('corrections.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('requests.data.0.attendance_record.id', $record->id)
            ->missing('requests.data.0.attendance_record.geofence_status')
            ->missing('requests.data.0.original_values')
            ->missing('requests.data.0.review_notes')
            ->missing('requests.data.0.endorsement_notes')
            ->missing('requests.data.0.reviewer')
            ->missing('records.data.0.distance_meters'));
    $this->get(route('outside-work.index'))
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.status', 'awaiting')->missing('records.data.0.review_notes'));

    $officeAdmin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($officeAdmin)->get(route('admin.corrections.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('requests.data.0.original_values.transaction_number', $record->transaction_number)
            ->missing('requests.data.0.original_values.geofence_status')
            ->missing('requests.data.0.attendance_record.distance_meters'));
});

test('office admins manage scoped QR codes without monitoring metadata', function () {
    $workplace = Workplace::factory()->create();
    $admin = User::factory()->admin()->create(['workplace_id' => $workplace->id]);
    $code = AccessCode::factory()->create(['workplace_id' => $workplace->id]);

    $this->actingAs($admin)->get(route('admin.workplaces.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('workplaces.0.id', $workplace->id)
            ->missing('workplaces.0.latitude')
            ->missing('workplaces.0.geofence_radius_meters')
            ->missing('workplaces.0.attendance_records_count'));
    $this->get(route('admin.access-codes.index'))->assertForbidden();
    $this->get(route('admin.access-codes.show', $code))->assertForbidden();
});

test('opening the QR link passes the scanned code to the dashboard', function () {
    $employee = employeeAt();

    $this->actingAs($employee->user)
        ->get(route('attendance.scan', ['c' => 'abc123']))
        ->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))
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
    'access codes' => ['admin.access-codes.index', [], 'admin/access-codes/Index'],
    'workplaces' => ['admin.workplaces.index', [], 'admin/workplaces/Index'],
    'new workplace' => ['admin.workplaces.create', [], 'admin/workplaces/Form'],
    'employees' => ['admin.employees.index', [], 'admin/employees/Index'],
    'new employee' => ['admin.employees.create', [], 'admin/employees/Form'],
    'outside work' => ['admin.outside-work.index', [], 'admin/OutsideWork'],
    'corrections' => ['admin.corrections.index', [], 'admin/Corrections'],
    'audit log' => ['admin.audit-logs.index', [], 'admin/AuditLogs'],
]);

test('admin pages render for administrators', function (string $routeName, array $parameters, string $component) {
    AttendancePhoto::factory()->create();

    $this->actingAs(User::factory()->humanResources()->create())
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

test('the attendance detail page does not expose archived attendance photos', function () {
    $photo = AttendancePhoto::factory()->create();

    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.attendance.show', $photo->attendance_record_id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/Show')
            ->where('record.id', $photo->attendance_record_id)
            ->where('photoUrl', null)
            ->missing('record.photo'));

    $this->get(route('admin.attendance.photo', $photo->attendance_record_id))->assertNotFound();
});

test('the code detail shows status without exposing the personal code', function () {
    $admin = User::factory()->humanResources()->create();
    $active = AccessCode::factory()->issuedTo(employeeAt())->create();
    $expired = AccessCode::factory()->issuedTo(employeeAt())->expired()->create();

    $this->actingAs($admin)
        ->get(route('admin.access-codes.show', $active))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/access-codes/Show')
            ->missing('accessCode.code')
            ->where('accessCode.status', 'approved')
            ->missing('qrPayload')
            ->missing('qrSvg'));

    $this->actingAs($admin)
        ->get(route('admin.access-codes.show', $expired))
        ->assertInertia(fn (Assert $page) => $page->where('accessCode.status', 'expired')->missing('qrSvg'));
});

test('map totals cover the complete selection including records without coordinates', function () {
    $employee = employeeAt();
    $records = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace);
    $records->count(501)->create();
    $records->create(['latitude' => null, 'longitude' => null, 'geofence_status' => GeofenceStatus::Unverified]);

    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.map'))->assertInertia(fn (Assert $page) => $page
        ->where('counts.total', 502)->where('counts.located', 501)->where('counts.within', 501)
        ->where('counts.unverified', 1)->has('records.data', 500));
    $this->get(route('admin.map', ['geofence_status' => 'unverified']))->assertInertia(fn (Assert $page) => $page
        ->where('counts.total', 1)->where('counts.located', 0)->has('records.data', 0));
    $this->get(route('admin.map', ['date_from' => '2026-12-12', 'date_to' => '2026-12-11']))->assertSessionHasErrors('date_to');
});
