<?php

use App\Enums\AttendanceType;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use App\Models\Workplace;
use App\Services\Attendance\DailyTimeRecord;
use Database\Seeders\DatabaseSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('the demo seed provides working requests for both review paths and can be run again', function () {
    $this->freezeSecond();
    $this->seed(DatabaseSeeder::class);

    $clusterHead = User::query()->where('role', UserRole::ClusterHead)->sole();
    $hr = User::query()->where('role', UserRole::HumanResources)->sole();
    $fieldOfficer = User::query()->where('role', UserRole::FieldOfficer)->sole()->employee;
    $opd = User::query()->where('role', UserRole::Opd)->sole()->employee;
    expect($fieldOfficer)->not->toBeNull()->default_workplace_id->toBe($clusterHead->workplace_id);
    expect($opd)->not->toBeNull();

    $seededEndorsement = AuditLog::query()->where('action', 'outside_work.endorsed')->sole();
    expect($seededEndorsement)->actor_role->toBe('cluster_head')->workplace_id->toBe($fieldOfficer->default_workplace_id);
    $seededEndorsement->update(['actor_role' => null]);
    $seededApproval = AuditLog::query()->where('action', 'outside_work.approved')->sole();
    expect($seededApproval)->actor_role->toBe('hr')->workplace_id->toBe($opd->default_workplace_id);

    $fieldRequest = $fieldOfficer->outsideWorkRecords()->where('status', RequestStatus::Pending)->sole();
    $opdRequest = $opd->outsideWorkRecords()->where('status', RequestStatus::Pending)->sole();
    $this->actingAs($clusterHead)->post(route('admin.outside-work.review', $fieldRequest), ['decision' => 'approve'])->assertRedirect();
    expect($fieldRequest->refresh())->status->toBe(RequestStatus::Endorsed)->endorsed_by->toBe($clusterHead->id);

    $this->actingAs($hr)->post(route('admin.outside-work.review', $fieldRequest), ['decision' => 'approve'])->assertRedirect();
    $this->post(route('admin.outside-work.review', $opdRequest), ['decision' => 'approve'])->assertRedirect();

    $this->seed(DatabaseSeeder::class);
    expect($seededEndorsement->refresh()->actor_role)->toBe('cluster_head');

    foreach ([$fieldOfficer, $opd] as $employee) {
        expect($employee->outsideWorkRecords()->count())->toBe(2);
        expect($employee->attendanceRecords()->count())->toBe(2);
    }
    expect(User::query()->where('role', UserRole::FieldOfficer)->sole()->employee->id)->toBe($fieldOfficer->id);
    expect(User::query()->where('role', UserRole::Opd)->sole()->employee->id)->toBe($opd->id);
    expect($fieldRequest->refresh())->status->toBe(RequestStatus::Approved)->reviewed_by->toBe($hr->id);
    expect($opdRequest->refresh())->status->toBe(RequestStatus::Approved)->reviewed_by->toBe($hr->id)->endorsed_by->toBeNull();

    $this->get(route('admin.audit-logs.index'))->assertInertia(fn (Assert $page) => $page
        ->where('filters.actor_role', 'all')->has('logs.data', 5));
    $this->get(route('admin.audit-logs.index', [
        'actor_role' => 'cluster_head',
        'workplace_id' => $clusterHead->workplace_id,
    ]))->assertInertia(fn (Assert $page) => $page->has('logs.data', 2)->where('logs.data.0.user', 'CHDemo'));

    $director = User::query()->where('name', 'PDDemo')->sole();
    $this->actingAs($director)->get(route('admin.attendance.show', $fieldOfficer->attendanceRecords()->firstOrFail()))
        ->assertInertia(fn (Assert $page) => $page->where('record.geofence_status', 'outside')->where('record.is_simulated', true));
});

test('only the assigned Cluster Head can endorse Field Officer Official Business before HR credits the DTR', function () {
    $officer = employeeAt();
    $officer->user->update(['role' => UserRole::FieldOfficer]);
    $opd = employeeAt($officer->defaultWorkplace);
    $opd->user->update(['role' => UserRole::Opd]);
    $clusterHead = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $officer->default_workplace_id]);
    $otherHead = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => Workplace::factory()]);
    $officeAdmin = User::factory()->admin()->create(['workplace_id' => $officer->default_workplace_id]);
    $hr = User::factory()->humanResources()->create();
    $day = today();

    $this->actingAs($officer->user)->post(route('outside-work.store'), [
        'activity_name' => 'Site visit',
        'reason' => 'Inspect a project',
        'work_date' => $day->toDateString(),
        'period' => 'morning',
        'location' => 'Pasig',
    ])->assertRedirect(route('outside-work.index'));
    $request = OutsideWorkRecord::sole();
    $opdRequest = OutsideWorkRecord::factory()->for($opd)->create();
    $url = route('admin.outside-work.review', $request);
    $dtr = fn () => app(DailyTimeRecord::class)->rows($officer, $day, $day)[0]['morning'];

    $this->actingAs($hr)->post($url, ['decision' => 'approve'])->assertRedirect();
    expect($request->fresh()->status)->toBe(RequestStatus::Pending)->and($dtr())->toBeNull();

    foreach ([$otherHead, $officeAdmin] as $unassigned) {
        $this->actingAs($unassigned)->post($url, ['decision' => 'approve'])->assertNotFound();
    }
    $this->actingAs($clusterHead)->get(route('dashboard'))->assertRedirect(route('admin.outside-work.index'));
    $this->get(route('admin.outside-work.index'))->assertInertia(fn (Assert $page) => $page->has('records.data', 1)
        ->where('records.data.0.id', $request->id)->where('records.data.0.can_review', true));
    $this->post(route('admin.outside-work.review', $opdRequest), ['decision' => 'approve'])->assertNotFound();
    $this->post($url, ['decision' => 'reject'])->assertSessionHasErrors('decision');
    $this->post($url, ['decision' => 'approve'])->assertRedirect();
    expect($request->fresh())->status->toBe(RequestStatus::Endorsed)->endorsed_by->toBe($clusterHead->id);
    expect($dtr())->toBeNull();

    $this->actingAs($hr)->post($url, ['decision' => 'approve'])->assertRedirect();
    expect($request->fresh())->status->toBe(RequestStatus::Approved)->reviewed_by->toBe($hr->id);
    expect($dtr())->toBe('OB Site visit @ Pasig');
});

test('HR can directly finalize OPD Official Business and corrections', function () {
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::Opd]);
    $record = OutsideWorkRecord::factory()->for($employee)->create();
    $correction = CorrectionRequest::factory()->for($employee)->create([
        'type' => 'missing_time_in',
        'attendance_record_id' => null,
        'proposed_time' => now()->setTime(8, 0),
        'proposed_end_time' => null,
    ]);
    $hr = User::factory()->humanResources()->create();

    $this->actingAs($hr)->get(route('admin.outside-work.index'))
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.can_review', true)->where('records.data.0.can_return', false));
    $this->get(route('admin.corrections.index'))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data.0.can_review', true));
    $this->post(route('admin.outside-work.review', $record), ['decision' => 'approve'])->assertRedirect();
    $this->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])->assertRedirect();

    expect($record->fresh())->status->toBe(RequestStatus::Approved)->endorsed_by->toBeNull();
    expect($correction->fresh())->status->toBe(RequestStatus::Approved)->reviewed_by->toBe($hr->id);
});

test('HR cannot approve a second Field Officer punch of the same type on a workday', function (AttendanceType $existingType) {
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $day = today()->subDay();
    $existing = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create([
        'type' => $existingType,
        'effective_at' => $day->setTime($existingType === AttendanceType::TimeIn ? 8 : 17, 0),
    ]);
    $request = CorrectionRequest::factory()->for($employee)->create([
        'type' => CorrectionType::MissingTimeIn,
        'status' => RequestStatus::Endorsed,
        'proposed_time' => $day->setTime(8, 15),
        'proposed_end_time' => $day->setTime(17, 15),
    ]);

    $this->actingAs(User::factory()->humanResources()->create())
        ->post(route('admin.corrections.review', $request), ['decision' => 'approve'])->assertRedirect();

    expect($request->refresh()->status)->toBe(RequestStatus::Endorsed);
    expect($employee->attendanceRecords()->sole()->id)->toBe($existing->id);
})->with([AttendanceType::TimeIn, AttendanceType::TimeOut]);

test('HR cannot approve a Field Officer correction that splits or reverses an existing pair', function (int $dayOffset, int $hour) {
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $day = today()->subDays(2);
    $arrival = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create([
        'effective_at' => $day->setTime(8, 0),
    ]);
    $departure = AttendanceRecord::factory()->timeOutFor($arrival)->create([
        'effective_at' => $day->setTime(17, 0),
    ]);
    $request = CorrectionRequest::factory()->for($employee)->for($departure, 'attendanceRecord')->create([
        'type' => CorrectionType::IncorrectAttendance,
        'status' => RequestStatus::Endorsed,
        'proposed_time' => $day->addDays($dayOffset)->setTime($hour, 0),
    ]);

    $this->actingAs(User::factory()->humanResources()->create())
        ->post(route('admin.corrections.review', $request), ['decision' => 'approve'])->assertRedirect();

    expect($request->refresh()->status)->toBe(RequestStatus::Endorsed);
    expect($departure->refresh()->effective_at->toIso8601String())->toBe($day->setTime(17, 0)->toIso8601String());
})->with([
    'time-out on a different day' => [1, 17],
    'time-out before time-in' => [0, 7],
]);

test('HR can restore a Field Officer pair once both proposed punches fall on the same workday', function () {
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $day = today()->subDays(2);
    $request = CorrectionRequest::factory()->for($employee)->create([
        'type' => CorrectionType::MissingTimeIn,
        'status' => RequestStatus::Endorsed,
        'proposed_time' => $day->setTime(8, 15),
        'proposed_end_time' => $day->addDay()->setTime(17, 0),
    ]);
    $review = route('admin.corrections.review', $request);

    $this->actingAs(User::factory()->humanResources()->create())
        ->post($review, ['decision' => 'approve'])->assertRedirect();
    expect($request->refresh()->status)->toBe(RequestStatus::Endorsed);
    expect($employee->attendanceRecords()->count())->toBe(0);

    $request->update(['proposed_end_time' => $day->setTime(17, 0)]);
    $this->post($review, ['decision' => 'approve'])->assertRedirect();

    expect($request->refresh()->status)->toBe(RequestStatus::Approved);
    expect(app(DailyTimeRecord::class)->rows($employee, $day, $day)[0]['punches'])
        ->toBe(['8:15 AM', '12:00 PM', '1:00 PM', '5:00 PM']);
});

test('HR can assign the new roles without replacing attendance profiles', function () {
    $employee = employeeAt();
    $hr = User::factory()->humanResources()->create();
    $pendingReview = OutsideWorkRecord::factory()->for($employee)->create(['status' => RequestStatus::Endorsed]);
    $payload = $employee->only(['full_name', 'employee_code', 'default_workplace_id', 'is_active']) + ['email' => $employee->user->email];

    $this->actingAs($hr)->put(route('admin.employees.update', $employee), $payload + ['role' => 'field_officer'])
        ->assertRedirect(route('admin.employees.index'));
    expect($employee->fresh()->attendanceRole())->toBe(UserRole::FieldOfficer);
    expect($pendingReview->refresh()->status)->toBe(RequestStatus::Pending);

    $this->post(route('admin.employees.store'), [
        'role' => 'cluster_head',
        'full_name' => 'Cluster lead',
        'default_workplace_id' => $employee->default_workplace_id,
        'password' => 'password',
    ])->assertRedirect(route('admin.employees.index'));
    $head = User::query()->where('role', UserRole::ClusterHead)->sole();
    expect($head->workplace_id)->toBe($employee->default_workplace_id)->and($head->employee)->toBeNull();

    $this->post(route('admin.employees.store'), [
        'role' => 'opd',
        'full_name' => 'OPD staff',
        'employee_code' => 'OPD-NEW',
        'password' => 'password',
    ])->assertRedirect(route('admin.employees.index'));
    expect(Employee::query()->where('employee_code', 'OPD-NEW')->sole()->attendanceRole())->toBe(UserRole::Opd);
});
