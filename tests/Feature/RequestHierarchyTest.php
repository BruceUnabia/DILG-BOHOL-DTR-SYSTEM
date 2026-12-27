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

    $seededFieldApproval = AuditLog::query()->where('action', 'outside_work.endorsed')->where('user_id', $clusterHead->id)->sole();
    expect($seededFieldApproval)->actor_role->toBe('cluster_head')->workplace_id->toBe($fieldOfficer->default_workplace_id);
    $seededFieldApproval->update(['actor_role' => null]);
    $seededApproval = AuditLog::query()->where('action', 'outside_work.approved')->where('user_id', $hr->id)->where('workplace_id', $opd->default_workplace_id)->sole();
    expect($seededApproval)->actor_role->toBe('hr')->workplace_id->toBe($opd->default_workplace_id);

    $fieldRequest = $fieldOfficer->outsideWorkRecords()->where('status', RequestStatus::Pending)->sole();
    $opdRequest = $opd->outsideWorkRecords()->where('status', RequestStatus::Pending)->sole();
    $this->actingAs($clusterHead)->post(route('admin.outside-work.review', $fieldRequest), ['decision' => 'approve'])->assertRedirect();
    expect($fieldRequest->refresh())->status->toBe(RequestStatus::Endorsed)->endorsed_by->toBe($clusterHead->id);

    $this->actingAs($hr)->post(route('admin.outside-work.review', $fieldRequest), ['decision' => 'approve'])->assertRedirect();
    $this->post(route('admin.outside-work.review', $opdRequest), ['decision' => 'approve'])->assertRedirect();

    $this->seed(DatabaseSeeder::class);
    expect($seededFieldApproval->refresh()->actor_role)->toBe('cluster_head');

    foreach ([$fieldOfficer, $opd] as $employee) {
        expect($employee->outsideWorkRecords()->count())->toBe(2);
        expect($employee->attendanceRecords()->count())->toBe(2);
    }
    expect(User::query()->where('role', UserRole::FieldOfficer)->sole()->employee->id)->toBe($fieldOfficer->id);
    expect(User::query()->where('role', UserRole::Opd)->sole()->employee->id)->toBe($opd->id);
    expect($fieldRequest->refresh())->status->toBe(RequestStatus::Approved)->reviewed_by->toBe($hr->id)->endorsed_by->toBe($clusterHead->id);
    expect($opdRequest->refresh())->status->toBe(RequestStatus::Approved)->reviewed_by->toBe($hr->id)->endorsed_by->toBeNull();

    $this->get(route('admin.audit-logs.index'))->assertInertia(fn (Assert $page) => $page
        ->where('filters.actor_role', 'all')->has('logs.data', 6));
    $this->get(route('admin.audit-logs.index', [
        'actor_role' => 'cluster_head',
        'workplace_id' => $clusterHead->workplace_id,
    ]))->assertInertia(fn (Assert $page) => $page->has('logs.data', 2)->where('logs.data.0.user', 'CHDemo'));

    $director = User::query()->where('name', 'PDDemo')->sole();
    $this->actingAs($director)->get(route('admin.attendance.show', $fieldOfficer->attendanceRecords()->firstOrFail()))
        ->assertInertia(fn (Assert $page) => $page->where('record.geofence_status', 'outside')->where('record.is_simulated', true));
});

test('Field Officer Official Business requires assigned Cluster Head acceptance then HR approval for DTR credit', function () {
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
    $this->post($url, ['decision' => 'approve'])->assertRedirect();
    expect($request->fresh())->status->toBe(RequestStatus::Endorsed)->endorsed_by->toBe($clusterHead->id)->reviewed_by->toBeNull();
    $this->getJson(route('notifications'))->assertJsonMissingPath('business-awaiting');
    $this->post($url, ['decision' => 'approve'])->assertRedirect();
    $this->post($url, ['decision' => 'reject'])->assertRedirect();
    expect($request->fresh()->status)->toBe(RequestStatus::Endorsed)->and($dtr())->toBeNull();
    $this->actingAs($officer->user)->get(route('outside-work.index'))->assertInertia(fn (Assert $page) => $page
        ->where('records.0.status', 'awaiting')->where('records.0.awaiting_hr', true));
    $this->actingAs($hr)->getJson(route('notifications'))->assertJsonPath('business-awaiting.count', 2);
    $this->get(route('admin.outside-work.index', ['status' => 'awaiting', 'review' => 1]))
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 2));
    $this->post($url, ['decision' => 'approve'])->assertSessionHasNoErrors();
    expect($request->fresh())->status->toBe(RequestStatus::Approved)->reviewed_by->toBe($hr->id)->endorsed_by->toBe($clusterHead->id);
    expect($dtr())->toBe('OB Site visit @ Pasig');
    $this->actingAs($hr)->post($url, ['decision' => 'reject'])->assertRedirect();
    expect($request->fresh()->status)->toBe(RequestStatus::Approved);
});

test('HR can return Field Officer Official Business to the Cluster Head and reject it after renewed acceptance', function () {
    $officer = employeeAt();
    $officer->user->update(['role' => UserRole::FieldOfficer]);
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $officer->default_workplace_id]);
    $hr = User::factory()->humanResources()->create();
    $business = OutsideWorkRecord::factory()->for($officer)->create(['work_date' => today()]);
    $url = route('admin.outside-work.review', $business);

    $this->actingAs($head)->post($url, ['decision' => 'approve'])->assertSessionHasNoErrors();
    $this->actingAs($hr)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.pendingOutsideWork', 1));
    $this->get(route('admin.outside-work.index'))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.can_review', true)->where('records.data.0.can_return', true));
    $this->post($url, ['decision' => 'return', 'notes' => 'Verify the dates'])->assertSessionHasNoErrors();
    $this->post($url, ['decision' => 'approve'])->assertRedirect();
    expect($business->refresh()->status)->toBe(RequestStatus::Returned);
    $this->actingAs($head)->getJson(route('notifications'))->assertJsonPath('business-awaiting.count', 1);
    $this->post($url, ['decision' => 'approve', 'notes' => 'Dates confirmed'])->assertSessionHasNoErrors();
    $this->actingAs($hr)->post($url, ['decision' => 'reject', 'notes' => 'Trip cancelled'])->assertSessionHasNoErrors();
    expect($business->refresh())->status->toBe(RequestStatus::Rejected)->reviewed_by->toBe($hr->id)
        ->endorsed_by->toBe($head->id)->endorsement_notes->toBe('Dates confirmed');
    $this->getJson(route('notifications'))->assertJsonMissingPath('business-awaiting');
});

test('only the assigned Cluster Head can reject Field Officer requests at the workplace stage', function (RequestStatus $status) {
    $officer = employeeAt();
    $officer->user->update(['role' => UserRole::FieldOfficer]);
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $officer->default_workplace_id]);
    $other = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => Workplace::factory()]);
    $hr = User::factory()->humanResources()->create();
    $records = [];
    if ($status !== RequestStatus::Endorsed) {
        $records['outside-work'] = OutsideWorkRecord::factory()->for($officer)->create(['status' => $status]);
    }
    $correction = CorrectionRequest::factory()->for($officer)->create(['status' => $status]);

    $this->actingAs($hr)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.pendingOutsideWork', 0)->where('stats.pendingCorrections', 0));
    $this->get(route('admin.corrections.index'))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.can_review', false)->where('requests.data.0.can_return', false));
    if ($status !== RequestStatus::Endorsed) {
        $this->get(route('admin.outside-work.index'))->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.can_review', false)->where('records.data.0.can_return', false));
    }

    foreach (['corrections' => $correction, ...$records] as $section => $record) {
        $url = route("admin.{$section}.review", $record);
        $this->actingAs($other)->post($url, ['decision' => 'reject'])->assertNotFound();
        $this->actingAs($hr)->post($url, ['decision' => 'reject'])->assertRedirect();
        $this->post($url, ['decision' => 'return', 'notes' => 'Review again'])->assertRedirect();
        expect($record->refresh()->status)->toBe($status);
        $this->actingAs($head)->post($url, ['decision' => 'reject', 'notes' => 'Incorrect dates'])->assertSessionHasNoErrors();
        expect($record->refresh())->status->toBe(RequestStatus::Rejected)->reviewed_by->toBe($head->id)
            ->review_notes->toBe('Incorrect dates');
        $this->post($url, ['decision' => 'approve'])->assertRedirect();
        expect($record->refresh()->status)->toBe(RequestStatus::Rejected);
    }
    $this->getJson(route('notifications'))->assertJsonCount(0);
    expect($officer->attendanceRecords()->count())->toBe(0);
})->with([RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned]);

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

    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($head)->post(route('admin.corrections.review', $correction), ['decision' => 'reject'])->assertNotFound();
    $this->actingAs($hr)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.pendingCorrections', 1)->where('stats.pendingOutsideWork', 1));
    $alerts = $this->getJson(route('notifications'))->assertJsonPath('corrections-review.count', 1)
        ->assertJsonPath('business-awaiting.count', 1);
    $this->get($alerts->json('corrections-review.href'))->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 1)->where('requests.data.0.id', $correction->id));
    $this->get(route('admin.outside-work.index'))
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.can_review', true)->where('records.data.0.can_return', false));
    $this->get(route('admin.corrections.index'))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data.0.can_review', true));
    $this->post(route('admin.outside-work.review', $record), ['decision' => 'approve'])->assertRedirect();
    $this->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])->assertRedirect();

    expect($record->fresh())->status->toBe(RequestStatus::Approved)->endorsed_by->toBeNull();
    expect($correction->fresh())->status->toBe(RequestStatus::Approved)->reviewed_by->toBe($hr->id);
});

test('a Cluster Head cannot approve a second Field Officer punch of the same type on a workday', function (AttendanceType $existingType) {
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

    $this->actingAs(User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]))
        ->post(route('admin.corrections.review', $request), ['decision' => 'approve'])->assertRedirect();

    expect($request->refresh()->status)->toBe(RequestStatus::Endorsed);
    expect($employee->attendanceRecords()->sole()->id)->toBe($existing->id);
})->with([AttendanceType::TimeIn, AttendanceType::TimeOut]);

test('a Cluster Head cannot approve a Field Officer correction that splits or reverses an existing pair', function (int $dayOffset, int $hour) {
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

    $this->actingAs(User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]))
        ->post(route('admin.corrections.review', $request), ['decision' => 'approve'])->assertRedirect();

    expect($request->refresh()->status)->toBe(RequestStatus::Endorsed);
    expect($departure->refresh()->effective_at->toIso8601String())->toBe($day->setTime(17, 0)->toIso8601String());
})->with([
    'time-out on a different day' => [1, 17],
    'time-out before time-in' => [0, 7],
]);

test('a Cluster Head can restore a Field Officer pair once both proposed punches fall on the same workday', function () {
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

    $this->actingAs(User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]))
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

    $opdAccount = [
        'role' => 'opd',
        'full_name' => 'OPD staff',
        'employee_code' => 'OPD-NEW',
        'password' => 'password',
    ];
    $this->post(route('admin.employees.store'), $opdAccount)->assertSessionHasErrors('default_workplace_id');
    $this->post(route('admin.employees.store'), $opdAccount + ['default_workplace_id' => null])->assertSessionHasErrors('default_workplace_id');
    $this->post(route('admin.employees.store'), $opdAccount + ['default_workplace_id' => $employee->default_workplace_id])
        ->assertRedirect(route('admin.employees.index'));
    $opd = Employee::query()->where('employee_code', 'OPD-NEW')->sole();
    expect($opd->attendanceRole())->toBe(UserRole::Opd)
        ->and($opd->default_workplace_id)->toBe($employee->default_workplace_id);
});

test('Official Business presents three statuses while preserving who can act', function () {
    $employee = employeeAt();
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $hr = User::factory()->humanResources()->create();
    foreach ([RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned, RequestStatus::Approved, RequestStatus::Rejected] as $status) {
        OutsideWorkRecord::factory()->for($employee)->create(['status' => $status, 'work_date' => today()]);
    }

    $this->actingAs($employee->user)->get(route('outside-work.index'))->assertInertia(fn (Assert $page) => $page
        ->where('records.0.status', 'rejected')->where('records.1.status', 'approved')
        ->where('records.2.status', 'awaiting')->where('records.3.status', 'awaiting')->where('records.4.status', 'awaiting')
        ->where('records.2.can_update_files', false)->where('records.3.can_update_files', false)->where('records.4.can_update_files', true));

    $this->actingAs($admin)->get(route('admin.outside-work.index', ['status' => 'awaiting']))
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 3)
            ->where('records.data.0.returned', true)->where('records.data.1.can_review', false));
    foreach ([[$admin, 2], [$hr, 1]] as [$reviewer, $count]) {
        $notification = $this->actingAs($reviewer)->getJson(route('notifications'))
            ->assertJsonPath('business-awaiting.count', $count)->json('business-awaiting');
        $this->get($notification['href'])->assertInertia(fn (Assert $page) => $page
            ->where('filters.status', 'awaiting')->where('filters.review', true)
            ->has('records.data', $count)->where('records.data.0.status', 'awaiting')
            ->where('records.data.0.can_review', true));
    }
    $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.pendingOutsideWork', 1));
    foreach (['approved', 'rejected'] as $status) {
        $this->get(route('admin.outside-work.index', ['status' => $status]))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.status', $status));
    }
});
