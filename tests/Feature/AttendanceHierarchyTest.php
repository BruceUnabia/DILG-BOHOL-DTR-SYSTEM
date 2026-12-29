<?php

use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\Attendance\DailyTimeRecord;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
});

test('a Field Officer can choose both punch times while the actual GPS reading and submission time are recorded', function () {
    $this->travelTo(now()->setTime(17, 15, 30));
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $location = insideLocation($employee->defaultWorkplace);

    $code = scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'attendance_time' => '08:20'])
        ->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'attendance_time' => '12:00', ...$location])
        ->assertUnprocessable()->assertJsonValidationErrors('attendance_time');
    expect($code->fresh())->use_count->toBe(0)->last_used_at->toBeNull();
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'attendance_time' => '08:20', ...$location])
        ->assertCreated()->assertJsonPath('data.effective_at', now()->setTime(8, 20)->toIso8601String());

    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', 'attendance_time' => '08:00', ...$location])
        ->assertUnprocessable()->assertJsonValidationErrors('attendance_time');
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', 'attendance_time' => '16:40', ...$location])
        ->assertCreated()->assertJsonPath('data.effective_at', now()->setTime(16, 40)->toIso8601String());

    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'attendance_time' => '09:00', ...$location])
        ->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', 'attendance_time' => '17:00', ...$location])
        ->assertUnprocessable()->assertJsonValidationErrors('type');

    $records = AttendanceRecord::query()->orderBy('id')->get();
    expect($records)->toHaveCount(2);
    foreach ($records as $record) {
        expect($record->recorded_at->toIso8601String())->toBe(now()->toIso8601String())
            ->and($record->geofence_status->value)->toBe('within')
            ->and((float) $record->latitude)->toBe((float) $location['latitude']);
    }
    expect($records[1]->paired_time_in_id)->toBe($records[0]->id);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('fieldOfficerAttendance.timeIn', now()->setTime(8, 20)->toIso8601String())
        ->where('fieldOfficerAttendance.timeOut', now()->setTime(16, 40)->toIso8601String()));
    $this->get(route('attendance.daily-time-record', ['date_from' => today()->toDateString(), 'date_to' => today()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.punches', ['8:20 AM', '12:00 PM', '1:00 PM', '4:40 PM']));

    $this->travelTo(now()->addDay()->setTime(8, 25));
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...$location])
        ->assertCreated()->assertJsonPath('data.effective_at', now()->toIso8601String());
});

test('a Field Officer can retry a future time-in when the time arrives and time out at noon', function () {
    $this->travelTo(now()->setTime(11, 58));
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $location = insideLocation($employee->defaultWorkplace);
    $code = scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), [
        'photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'attendance_time' => '11:59', ...$location,
    ])->assertUnprocessable()->assertJsonValidationErrors(['attendance_time' => 'Choose the current time or an earlier time today.']);
    expect($code->fresh()->use_count)->toBe(0);
    expect(AttendanceRecord::count())->toBe(0);

    $this->travelTo(now()->setTime(11, 59));
    $this->postJson(route('attendance.store'), [
        'photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'attendance_time' => '11:59', ...$location,
    ])->assertCreated();
    expect($code->fresh()->use_count)->toBe(1);

    $this->travelTo(now()->setTime(12, 0));
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), [
        'photo' => fakeSelfie(320, 320), 'type' => 'time_out', 'attendance_time' => '12:00', ...$location,
    ])->assertCreated();
    expect($employee->openTimeIn())->toBeNull();
});

test('a Field Officer who leaves during lunch gets credit up to noon and retains the actual time-out', function () {
    $this->travelTo(now()->setTime(12, 40));
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $location = insideLocation($employee->defaultWorkplace);
    $date = today()->toDateString();

    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'attendance_time' => '08:00', ...$location])->assertCreated();
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', 'attendance_time' => '12:30', ...$location])
        ->assertCreated()->assertJsonPath('data.effective_at', now()->setTime(12, 30)->toIso8601String());

    $this->get(route('attendance.daily-time-record', ['date_from' => $date, 'date_to' => $date]))
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.punches', ['8:00 AM', '12:00 PM', '', '']));
});

test('both roles use live server time by default and the phone camera QR link survives sign-in', function (UserRole $role) {
    $this->travelTo(now()->setTime(8, 15));
    $employee = employeeAt();
    $employee->user->update(['role' => $role]);
    $code = AccessCode::factory()->permanentFor($employee->defaultWorkplace)->create();
    $url = $code->qrPayload();

    $this->get($url)->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $employee->user->email, 'password' => 'password'])
        ->assertRedirect($url);
    $this->get($url)->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->component('employee/Dashboard')
        ->where('scannedCode', $code->token)->where('canSetAttendanceTime', $role === UserRole::FieldOfficer));
    $this->postJson(route('attendance.access'), ['code' => $code->token, 'scanned' => true])->assertOk();
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace)])
        ->assertCreated()->assertJsonPath('data.effective_at', now()->toIso8601String());
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('scannedCode', null)
        ->where('openTimeIn.type', 'time_in'));
})->with([UserRole::FieldOfficer, UserRole::ProgramCoordinator]);

test('Program Coordinator cannot provide a time override or record a punch without a location', function () {
    $this->travelTo(now()->setTime(8, 10));
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::ProgramCoordinator]);
    $location = insideLocation($employee->defaultWorkplace);
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'attendance_time' => '08:00', ...$location])
        ->assertUnprocessable()->assertJsonValidationErrors('attendance_time');
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in'])
        ->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...$location])->assertCreated();

    $this->travelTo(now()->setTime(12, 5));
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', 'attendance_time' => '14:00', ...$location])
        ->assertUnprocessable()->assertJsonValidationErrors('attendance_time');
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', ...$location])->assertCreated();

    $this->travelTo(now()->setTime(13, 10));
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...$location])->assertCreated();
    $this->travelTo(now()->setTime(17, 20));
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', ...$location])->assertCreated();

    $date = today()->toDateString();
    $this->get(route('attendance.daily-time-record', ['date_from' => $date, 'date_to' => $date]))
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.punches', ['8:10 AM', '12:05 PM', '1:10 PM', '5:20 PM']));
});

test('only HR can download a Field Officer DTR, including in consolidated reports', function () {
    $officer = employeeAt();
    $officer->user->update(['role' => UserRole::FieldOfficer]);
    $coordinator = employeeAt($officer->defaultWorkplace);
    $coordinator->user->update(['role' => UserRole::ProgramCoordinator]);
    $filters = ['employee_id' => $officer->id];
    $clusterHead = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $officer->default_workplace_id]);
    $officeAdmin = User::factory()->admin()->create(['workplace_id' => $officer->default_workplace_id]);
    $director = User::factory()->create(['role' => UserRole::ProvincialDirector]);
    $hr = User::factory()->humanResources()->create();

    $this->actingAs($officer->user)->get(route('attendance.daily-time-record'))
        ->assertInertia(fn (Assert $page) => $page->where('canDownload', false));
    $this->get(route('attendance.download-daily-time-record'))->assertForbidden();
    $this->get(route('attendance.download-daily-time-record', ['format' => 'print']))->assertForbidden();

    foreach ([$clusterHead, $officeAdmin, $director] as $reviewer) {
        $this->actingAs($reviewer)->get(route('admin.daily-time-record.download', $filters))->assertForbidden();
        $this->get(route('admin.daily-time-record.download', $filters + ['format' => 'print']))->assertForbidden();
    }
    $this->get(route('admin.daily-time-record.index', $filters))
        ->assertInertia(fn (Assert $page) => $page->where('reports.data.0.canDownload', false));
    $this->get(route('admin.daily-time-record.index'))
        ->assertInertia(fn (Assert $page) => $page->where('reports.data', function ($reports) use ($officer, $coordinator): bool {
            $permissions = collect($reports)->pluck('canDownload', 'id');

            return $permissions[$coordinator->id] && ! $permissions[$officer->id];
        }));
    $consolidated = $this->get(route('admin.daily-time-record.download'))->assertOk();
    expect($consolidated->streamedContent())->toContain($coordinator->employee_code)->not->toContain($officer->employee_code);

    $this->actingAs($hr)->get(route('admin.daily-time-record.download', $filters))->assertOk();
    $this->get(route('admin.daily-time-record.download', $filters + ['format' => 'xlsx']))->assertOk();
    $this->get(route('admin.daily-time-record.download', $filters + ['format' => 'print']))->assertOk();
    $this->actingAs($coordinator->user)->get(route('attendance.daily-time-record'))
        ->assertInertia(fn (Assert $page) => $page->where('canDownload', false));
    $this->get(route('attendance.download-daily-time-record'))->assertForbidden();
    $this->get(route('attendance.download-daily-time-record', ['format' => 'print']))->assertForbidden();
});

test('prior missing time-outs require filing before time-in and allow both punches while awaiting review', function (UserRole $role) {
    $this->travelTo(today()->setTime(9, 0));
    $employee = employeeAt();
    $employee->user->update(['role' => $role]);
    $day = today()->subDay()->toImmutable();
    $arrival = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create([
        'recorded_at' => $day->setTime(8, 0), 'effective_at' => $day->setTime(8, 0),
    ]);
    $punches = fn () => app(DailyTimeRecord::class)->rows($employee, $day, $day)[0]['punches'];
    $code = scanWorkplaceCode($this, $employee);
    $punch = fn () => $this->postJson(route('attendance.store'), ['type' => 'time_in', 'photo' => fakeSelfie(320, 320), ...insideLocation($employee->defaultWorkplace)]);
    $punch()->assertJsonValidationErrors('type');
    expect($code->fresh()->use_count)->toBe(0);
    $payload = ['type' => 'missing_time_out', 'attendance_record_id' => $arrival->id, 'proposed_time' => $day->setTime(17, 0)->toDateTimeString(), 'reason' => 'Missed time-out'];
    $this->post(route('corrections.store'), $payload)->assertRedirectToRoute('dashboard');
    $this->post(route('corrections.store'), $payload)->assertSessionHasErrors('attendance_record_id');
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('requiresMissingTimeOutCorrection', true)->where('awaitingTimeOut', true)->where('isProgramCoordinator', $role === UserRole::ProgramCoordinator));
    $punch()->assertCreated();
    expect($employee->openTimeIn()->effective_at->isToday())->toBeTrue();
    $this->travelTo(today()->setTime(17, 0));
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['type' => 'time_out', 'photo' => fakeSelfie(320, 320), ...insideLocation($employee->defaultWorkplace)])->assertCreated();
    expect($punches())->toBe(['', '', '', '']);
    $reviewer = $role === UserRole::ProgramCoordinator ? User::factory()->humanResources()->create()
        : User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($reviewer)->post(route('admin.corrections.review', $employee->correctionRequests()->sole()), ['decision' => 'approve'])->assertSessionHasNoErrors();
    expect($punches())->toBe($role === UserRole::ProgramCoordinator ? ['8:00 AM', '', '', '5:00 PM'] : ['8:00 AM', '12:00 PM', '1:00 PM', '5:00 PM'])
        ->and($employee->openTimeIn())->toBeNull();
})->with([UserRole::ProgramCoordinator, UserRole::FieldOfficer]);

test('a newer pending correction does not hide an earlier missed time-out', function (UserRole $role) {
    $this->travelTo(today()->setTime(9, 0));
    $employee = employeeAt();
    $employee->user->update(['role' => $role]);
    $arrivals = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace);
    $older = $arrivals->create(['effective_at' => today()->subDays(4)->setTime(8, 0)]);
    $recent = $arrivals->create(['effective_at' => today()->subDay()->setTime(8, 0)]);
    scanWorkplaceCode($this, $employee);
    $file = fn (AttendanceRecord $arrival) => $this->post(route('corrections.store'), [
        'type' => 'missing_time_out', 'attendance_record_id' => $arrival->id,
        'proposed_time' => $arrival->effective_at->copy()->setTime(17, 0)->toDateTimeString(),
        'reason' => 'Missed time-out',
    ])->assertRedirectToRoute('dashboard');
    $file($recent);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('openTimeIn.id', $older->id)->where('awaitingTimeOut', false));
    $punch = fn () => $this->postJson(route('attendance.store'), ['type' => 'time_in', 'photo' => fakeSelfie(320, 320), ...insideLocation($employee->defaultWorkplace)]);
    $punch()->assertJsonValidationErrors('type');
    $file($older);
    $punch()->assertCreated();
})->with([UserRole::ProgramCoordinator, UserRole::FieldOfficer]);

test('a completed Field Officer day blocks both new access requests and pending approvals', function () {
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $arrival = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create(['effective_at' => today()->setTime(8, 0)]);
    AttendanceRecord::factory()->timeOutFor($arrival)->create(['effective_at' => today()->setTime(17, 0)]);
    $this->actingAs($employee->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('canRequestCode', false));
    $this->post(route('attendance.request-access-code'), ['reason' => 'No camera'])->assertSessionHasErrors('reason');
    $ticket = AccessCodeRequest::factory()->for($employee)->create();
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($head)->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])->assertSessionHasErrors('decision');
    expect($ticket->fresh()->access_code_id)->toBeNull();
});

test('a Field Officer can submit an evening correction for final Cluster Head approval', function () {
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    $day = today()->subDay()->toDateString();
    $this->actingAs($employee->user)->get(route('corrections.index'))->assertInertia(fn (Assert $page) => $page->where('isFieldOfficer', true));
    $this->post(route('corrections.store'), ['type' => 'missing_time_in', 'proposed_time' => $day.' 20:00', 'proposed_end_time' => $day.' 21:00', 'reason' => 'Evening field duty'])->assertSessionHasNoErrors();
    $correction = $employee->correctionRequests()->sole();
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($head)->post(route('admin.corrections.review', $correction), ['decision' => 'approve'])->assertRedirect();
    expect($correction->refresh()->reviewed_by)->toBe($head->id);
    expect($employee->attendanceRecords()->orderBy('effective_at')->get()->map(fn (AttendanceRecord $record): string => $record->effective_at->format('H:i'))->all())->toBe(['20:00', '21:00']);
    $this->actingAs($employee->user)->post(route('corrections.store'), ['type' => 'incorrect_attendance', 'attendance_record_id' => $employee->attendanceRecords()->oldest('effective_at')->first()->id, 'proposed_time' => $day.' 22:00', 'reason' => 'Time adjustment'])->assertSessionHasErrors('proposed_time');
});
