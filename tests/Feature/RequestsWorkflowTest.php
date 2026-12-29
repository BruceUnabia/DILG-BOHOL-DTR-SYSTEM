<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\GeofenceStatus;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use App\Services\Attendance\DailyTimeRecord;
use Inertia\Testing\AssertableInertia as Assert;

test('employees file Official Business for office endorsement and HR approval', function () {
    $employee = employeeAt();
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $hr = User::factory()->humanResources()->create();

    $this->actingAs($employee->user)
        ->post(route('outside-work.store'), [
            'activity_name' => 'Client meeting',
            'remarks' => 'Obsolete field',
            'reason' => 'Contract signing',
            'work_date' => today()->toDateString(),
            'period' => 'morning',
            'location' => 'Makati',
        ])
        ->assertRedirect(route('outside-work.index'));

    $record = OutsideWorkRecord::sole();
    expect($record->remarks)->toBeNull();
    expect($record->status)->toBe(RequestStatus::Pending);
    expect($record->start_time)->toBeNull();
    expect($record->end_time)->toBeNull();

    $this->actingAs($hr)
        ->post(route('admin.outside-work.review', $record), ['decision' => 'approve'])
        ->assertRedirect();
    expect($record->fresh()->status)->toBe(RequestStatus::Pending);

    $this->actingAs($admin)
        ->post(route('admin.outside-work.review', $record), ['decision' => 'approve', 'notes' => 'OK'])
        ->assertRedirect();
    expect($record->fresh())->status->toBe(RequestStatus::Endorsed)->endorsed_by->toBe($admin->id);

    $this->actingAs($hr)
        ->post(route('admin.outside-work.review', $record), ['decision' => 'approve'])
        ->assertRedirect();

    expect($record->fresh())
        ->status->toBe(RequestStatus::Approved)
        ->reviewed_by->toBe($hr->id);
});

test('outside work requires an end time after the start time', function () {
    $employee = employeeAt();

    $this->actingAs($employee->user)
        ->post(route('outside-work.store'), [
            'activity_name' => 'Seminar', 'reason' => 'Training', 'work_date' => today()->toDateString(),
            'start_time' => '15:00', 'end_time' => '09:00', 'location' => 'Pasig',
        ])
        ->assertSessionHasErrors('end_time');
});

test('approving a missing time-out adds a correction time-out and keeps the original time-in', function () {
    $this->freezeTime();
    $employee = employeeAt();
    $attendanceDay = today()->subDays(46);
    $timeIn = AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'recorded_at' => $attendanceDay->copy()->setTime(8, 0),
        'effective_at' => $attendanceDay->copy()->setTime(8, 0),
    ]);
    $day = $attendanceDay->toImmutable();
    $report = app(DailyTimeRecord::class);
    $punches = fn () => $report->rows($employee, $day, $day)[0]['punches'];
    expect($punches())->toBe(['', '', '', '']);
    $originalTimeIn = $timeIn->fresh()->toArray();
    $hr = User::factory()->humanResources()->create();
    $queue = route('admin.attendance.index', ['exception' => 'missing_time_out']);

    $this->actingAs($employee->user)
        ->get(route('attendance.history'))
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.missing_time_out', true));

    $this->get(route('corrections.index', ['record' => $timeIn->id, 'type' => 'missing_time_out']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('prefillMissingTimeOut', true)
            ->where('selectedRecordId', $timeIn->id)
            ->where('records.data.0.id', $timeIn->id));

    foreach ([$day->setTime(7, 59), $day->addDay()] as $invalidEnd) {
        $this->post(route('corrections.store'), [
            'type' => 'missing_time_out',
            'attendance_record_id' => $timeIn->id,
            'proposed_time' => $invalidEnd->toDateTimeString(),
            'reason' => 'Phone battery died.',
        ])->assertSessionHasErrors('proposed_time');
    }
    $this->get($queue)->assertForbidden();
    $this->actingAs($hr)->get($queue)
        ->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.id', $timeIn->id)
            ->where('records.data.0.latest_correction_status', null));

    $this->actingAs($employee->user)
        ->post(route('corrections.store'), [
            'type' => 'missing_time_out',
            'attendance_record_id' => $timeIn->id,
            'proposed_time' => $attendanceDay->copy()->setTime(17, 0)->toDateTimeString(),
            'reason' => 'Phone battery died.',
            'proposed_details' => 'Obsolete field',
        ])
        ->assertRedirect(route('corrections.index'));

    $correction = CorrectionRequest::sole();
    expect($correction->proposed_details)->toBeNull();

    $this->actingAs(User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]))
        ->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])
        ->assertRedirect();
    expect($correction->fresh()->status)->toBe(RequestStatus::Endorsed);

    expect($punches())->toBe(['', '', '', '']);
    $this->actingAs($hr)->get($queue)
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.latest_correction_status', 'endorsed'));

    $this->get(route('admin.corrections.index', ['record' => $timeIn->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 1)
            ->where('requests.data.0.id', $correction->id));

    $this->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])
        ->assertRedirect();

    $this->get($queue)
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 0));

    expect($punches())->toBe(['8:00 AM', '', '', '5:00 PM']);
    $timeOut = AttendanceRecord::query()->where('type', AttendanceType::TimeOut)->sole();

    expect($timeOut)
        ->paired_time_in_id->toBe($timeIn->id)
        ->source->toBe(AttendanceSource::Correction)
        ->effective_at->toDateTimeString()->toBe($attendanceDay->copy()->setTime(17, 0)->toDateTimeString())
        ->recorded_at->toDateTimeString()->toBe(now()->toDateTimeString())
        ->and($timeIn->fresh()->toArray())->toBe($originalTimeIn)
        ->and($correction->fresh()->status)->toBe(RequestStatus::Approved)
        ->and($employee->openTimeIn())->toBeNull();
});

test('attendance exception filters exclude same-day open time-ins and unverified entries generated by corrections', function () {
    $this->freezeTime();
    $employee = employeeAt();
    $workplaceId = $employee->default_workplace_id;
    $records = AttendanceRecord::factory()->state(['employee_id' => $employee->id, 'workplace_id' => $workplaceId]);
    $records->create();
    $outside = $records->create(['geofence_status' => GeofenceStatus::Outside]);
    $unverified = $records->create(['geofence_status' => GeofenceStatus::Unverified]);
    $records->create(['geofence_status' => GeofenceStatus::Unverified, 'source' => AttendanceSource::Correction]);
    $voided = $records->create(['geofence_status' => GeofenceStatus::Outside]);
    $voided->forceFill(['voided_at' => now()])->save();
    AttendanceRecord::factory()->create(['geofence_status' => GeofenceStatus::Outside]);

    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.attendance.index', ['exception' => 'all', 'workplace_id' => $workplaceId]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 2)
            ->where('records.data.0.id', $unverified->id)
            ->where('records.data.1.id', $outside->id));

    $this->get(route('admin.attendance.index', [
        'exception' => 'outside', 'workplace_id' => $workplaceId, 'date_to' => today()->toDateString(),
    ]))->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $outside->id));
});

test('a past time-in added today appears in employee history and the missing time-out queue', function () {
    $employee = employeeAt();
    $timeIn = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create([
        'recorded_at' => now(),
        'effective_at' => today()->subDay()->setTime(8, 0),
        'source' => AttendanceSource::Correction,
    ]);

    $this->actingAs($employee->user)->get(route('attendance.history'))
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.id', $timeIn->id)
            ->where('records.data.0.missing_time_out', true));

    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.attendance.index', ['exception' => 'missing_time_out']))
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)
            ->where('records.data.0.id', $timeIn->id)->where('records.data.0.missing_time_out', true));
});

test('a returned correction blocks a duplicate request for the same punch', function () {
    $employee = employeeAt();
    $timeIn = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create();
    CorrectionRequest::factory()->for($employee)->for($timeIn, 'attendanceRecord')->create([
        'status' => RequestStatus::Returned,
    ]);

    $response = $this->actingAs($employee->user)->post(route('corrections.store'), [
        'type' => 'incorrect_attendance',
        'attendance_record_id' => $timeIn->id,
        'proposed_time' => now()->subHour()->toDateTimeString(),
        'reason' => 'The original punch has the wrong time.',
    ]);

    $response->assertSessionHasErrors(['attendance_record_id' => 'There is already a pending request for this record.']);
    $this->assertDatabaseCount('correction_requests', 1);
});

test('approving an incorrect-time correction changes only the effective time and is audit logged', function () {
    $employee = employeeAt();
    $record = AttendanceRecord::factory()->create(['employee_id' => $employee->id, 'workplace_id' => $employee->default_workplace_id]);
    $recordedAt = $record->recorded_at->toDateTimeString();
    $proposedTime = now()->subHour();
    $correction = CorrectionRequest::factory()->create([
        'employee_id' => $employee->id,
        'attendance_record_id' => $record->id,
        'type' => 'incorrect_attendance',
        'proposed_time' => $proposedTime,
    ]);

    $this->actingAs(User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]))
        ->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])
        ->assertRedirect();
    expect($correction->fresh()->status)->toBe(RequestStatus::Endorsed);

    $this->actingAs(User::factory()->humanResources()->create())
        ->post(route('admin.corrections.review', $correction), ['decision' => 'approve']);

    $record->refresh();
    $log = AuditLog::query()->where('action', 'attendance.adjusted')->sole();

    expect($record->recorded_at->toDateTimeString())->toBe($recordedAt)
        ->and($record->effective_at->toDateTimeString())->toBe($proposedTime->toDateTimeString())
        ->and($log->old_values['effective_at'])->not->toBe($log->new_values['effective_at']);
});

test('approving a duplicate voids the record instead of deleting it', function () {
    $employee = employeeAt();
    $record = AttendanceRecord::factory()->create(['employee_id' => $employee->id, 'workplace_id' => $employee->default_workplace_id]);
    $correction = CorrectionRequest::factory()->create([
        'employee_id' => $employee->id,
        'attendance_record_id' => $record->id,
        'type' => 'duplicate_attendance',
        'proposed_time' => null,
    ]);

    $this->actingAs(User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]))
        ->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])
        ->assertRedirect();
    expect($correction->fresh()->status)->toBe(RequestStatus::Endorsed);

    $this->actingAs(User::factory()->humanResources()->create())
        ->post(route('admin.corrections.review', $correction), ['decision' => 'approve']);

    expect($record->fresh()->voided_at)->not->toBeNull()
        ->and(AttendanceRecord::count())->toBe(1);
});

test('rejecting a correction leaves attendance untouched', function () {
    $employee = employeeAt();
    $correction = CorrectionRequest::factory()->create(['employee_id' => $employee->id, 'type' => 'missing_time_in']);

    $this->actingAs(User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]))
        ->post(route('admin.corrections.review', $correction), ['decision' => 'reject', 'rejection_reason' => 'Check the work date.', 'notes' => 'No evidence']);

    expect($correction->fresh()->status)->toBe(RequestStatus::Rejected)
        ->and(AttendanceRecord::count())->toBe(0);
});

test('employees cannot reference another employee\'s attendance in a correction', function () {
    $owner = employeeAt();
    $other = employeeAt($owner->defaultWorkplace);
    $record = AttendanceRecord::factory()->create(['employee_id' => $owner->id, 'workplace_id' => $owner->default_workplace_id]);

    $this->actingAs($other->user)
        ->post(route('corrections.store'), [
            'type' => 'duplicate_attendance',
            'attendance_record_id' => $record->id,
            'reason' => 'Not mine',
        ])
        ->assertSessionHasErrors('attendance_record_id');

    expect(CorrectionRequest::count())->toBe(0);
});

test('employees cannot review requests', function () {
    $employee = employeeAt();
    $correction = CorrectionRequest::factory()->create(['employee_id' => $employee->id]);
    $outsideWork = OutsideWorkRecord::factory()->create(['employee_id' => $employee->id]);

    $this->actingAs($employee->user)
        ->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])
        ->assertForbidden();
    $this->actingAs($employee->user)
        ->post(route('admin.outside-work.review', $outsideWork), ['decision' => 'approve'])
        ->assertForbidden();

    expect($correction->fresh()->status)->toBe(RequestStatus::Pending)
        ->and($outsideWork->fresh()->status)->toBe(RequestStatus::Pending);
});

test('overlapping corrections are blocked at filing and again for older duplicates at HR approval', function () {
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::ProgramCoordinator]);
    $day = today()->subDay()->toDateString();
    $payload = ['type' => 'missing_time_in', 'proposed_time' => $day.' 08:00', 'proposed_end_time' => $day.' 12:00', 'reason' => 'Missed morning punches'];
    $this->actingAs($employee->user)->post(route('corrections.store'), $payload)->assertSessionHasNoErrors();
    $this->post(route('corrections.store'), $payload)->assertSessionHasErrors('proposed_time');
    $this->post(route('corrections.store'), [...$payload, 'proposed_time' => $day.' 09:00'])->assertSessionHasErrors('proposed_time');
    $first = CorrectionRequest::sole();
    $duplicate = $first->replicate();
    $duplicate->save();
    $this->actingAs(User::factory()->humanResources()->create())->post(route('admin.corrections.review', $first), ['decision' => 'approve'])->assertSessionHasNoErrors();
    $this->post(route('admin.corrections.review', $duplicate), ['decision' => 'approve'])->assertRedirect();
    expect($duplicate->fresh()->status)->toBe(RequestStatus::Pending);
    expect($employee->attendanceRecords()->count())->toBe(2);
    $this->actingAs($employee->user)->post(route('corrections.store'), [...$payload, 'proposed_time' => $day.' 11:00', 'proposed_end_time' => $day.' 17:00'])->assertSessionHasErrors('proposed_time');
    $this->post(route('corrections.store'), [...$payload, 'proposed_time' => $day.' 13:00', 'proposed_end_time' => $day.' 17:00'])->assertSessionHasNoErrors();
});

test('attendance defaults to work date and lets HR find duplicate punches by recording date', function () {
    $employee = employeeAt();
    AttendanceRecord::factory()->count(2)->for($employee)->for($employee->defaultWorkplace)->create(['effective_at' => today()->subDay()->setTime(8, 0), 'recorded_at' => now()]);
    $filter = ['date_from' => today()->toDateString(), 'exception' => 'duplicate'];
    $this->actingAs(User::factory()->humanResources()->create())->get(route('admin.attendance.index', $filter))->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
    $this->get(route('admin.attendance.index', [...$filter, 'date_basis' => 'recorded']))->assertInertia(fn (Assert $page) => $page->has('records.data', 2));
});

test('duplicate review shows both punches only within the reviewer’s assignment', function () {
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $arrival = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create(['effective_at' => today()->subDay()->setTime(8, 0)]);
    $departure = AttendanceRecord::factory()->timeOutFor($arrival)->create(['effective_at' => today()->subDay()->setTime(17, 0)]);
    $correction = CorrectionRequest::factory()->for($employee)->create(['attendance_record_id' => $arrival->id, 'type' => 'duplicate_attendance']);
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($head)->get(route('admin.corrections.index'))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.paired_time', $departure->effective_at->toIso8601String()));
    $correction->update(['attendance_record_id' => $departure->id]);
    $arrival->update(['workplace_id' => employeeAt()->default_workplace_id]);
    $this->get(route('admin.corrections.index'))->assertInertia(fn (Assert $page) => $page->where('requests.data.0.paired_time', null));
    $this->actingAs(User::factory()->humanResources()->create())->get(route('admin.corrections.index'))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.paired_time', $arrival->effective_at->toIso8601String()));
});

test('an unchanged time and a second duplicate report for the paired punch are refused', function () {
    $employee = employeeAt();
    $arrival = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create(['effective_at' => today()->subDay()->setTime(8, 0)]);
    $departure = AttendanceRecord::factory()->timeOutFor($arrival)->create(['effective_at' => today()->subDay()->setTime(17, 0)]);
    $this->actingAs($employee->user)->post(route('corrections.store'), [
        'type' => 'incorrect_attendance', 'attendance_record_id' => $arrival->id, 'proposed_time' => $arrival->effective_at->toDateTimeString(), 'reason' => 'Already fixed',
    ])->assertSessionHasErrors('proposed_time');
    $payload = ['type' => 'duplicate_attendance', 'reason' => 'Two copies of my shift'];
    $this->post(route('corrections.store'), [...$payload, 'attendance_record_id' => $arrival->id])->assertSessionHasNoErrors();
    $this->post(route('corrections.store'), [...$payload, 'attendance_record_id' => $departure->id])->assertSessionHasErrors('attendance_record_id');
    expect(CorrectionRequest::count())->toBe(1);
});
