<?php

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\RequestStatus;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\OutsideWorkRecord;
use App\Models\User;

test('employees file Official Business for office endorsement and HR approval', function () {
    $employee = employeeAt();
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $hr = User::factory()->humanResources()->create();

    $this->actingAs($employee->user)
        ->post(route('outside-work.store'), [
            'activity_name' => 'Client meeting',
            'reason' => 'Contract signing',
            'work_date' => today()->toDateString(),
            'period' => 'morning',
            'location' => 'Makati',
        ])
        ->assertRedirect(route('outside-work.index'));

    $record = OutsideWorkRecord::sole();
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
    $timeIn = AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'recorded_at' => now()->subDay()->setTime(8, 0),
        'effective_at' => now()->subDay()->setTime(8, 0),
    ]);
    $originalTimeIn = $timeIn->fresh()->toArray();

    $this->actingAs($employee->user)
        ->post(route('corrections.store'), [
            'type' => 'missing_time_out',
            'attendance_record_id' => $timeIn->id,
            'proposed_time' => now()->subDay()->setTime(17, 0)->toDateTimeString(),
            'reason' => 'Phone battery died.',
        ])
        ->assertRedirect(route('corrections.index'));

    $correction = CorrectionRequest::sole();

    $this->actingAs(User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]))
        ->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])
        ->assertRedirect();
    expect($correction->fresh()->status)->toBe(RequestStatus::Endorsed);

    $this->actingAs(User::factory()->humanResources()->create())
        ->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])
        ->assertRedirect();

    $timeOut = AttendanceRecord::query()->where('type', AttendanceType::TimeOut)->sole();

    expect($timeOut)
        ->paired_time_in_id->toBe($timeIn->id)
        ->source->toBe(AttendanceSource::Correction)
        ->effective_at->toDateTimeString()->toBe(now()->subDay()->setTime(17, 0)->toDateTimeString())
        ->recorded_at->toDateTimeString()->toBe(now()->toDateTimeString())
        ->and($timeIn->fresh()->toArray())->toBe($originalTimeIn)
        ->and($correction->fresh()->status)->toBe(RequestStatus::Approved)
        ->and($employee->openTimeIn())->toBeNull();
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
        ->post(route('admin.corrections.review', $correction), ['decision' => 'reject', 'notes' => 'No evidence']);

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
