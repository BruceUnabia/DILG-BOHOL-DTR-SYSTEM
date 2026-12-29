<?php

use App\Enums\AttendanceType;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AttendanceRecord;
use App\Models\Device;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
});

test('attendance cannot be submitted without scanning a workplace code first', function () {
    $employee = employeeAt();

    $this->actingAs($employee->user)
        ->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    expect(AttendanceRecord::count())->toBe(0);
});

test('a scanned employee can time in and the server clock is used', function () {
    $this->travelTo(now()->setTime(8, 1, 30));
    $employee = employeeAt();
    $accessCode = scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320),
        'type' => 'time_in',
        ...insideLocation($employee->defaultWorkplace),
        'recorded_at' => '2020-01-01 00:00:00',
        'device_id' => '6f1c1d2e-5e4b-4b8a-9f0e-0d6b8a7b9c10',
    ])
        ->assertCreated()
        ->assertJsonPath('data.transaction_number', 'DTR-00001')
        ->assertJsonMissingPath('data.geofence_status')
        ->assertJsonMissingPath('data.latitude')
        ->assertJsonMissingPath('data.gps_accuracy_meters');

    expect(AttendanceRecord::sole())
        ->type->toBe(AttendanceType::TimeIn)
        ->recorded_at->toDateTimeString()->toBe(now()->toDateTimeString())
        ->access_code_id->toBe($accessCode->id)
        ->workplace_id->toBe($employee->default_workplace_id)
        ->geofence_status->toBe(GeofenceStatus::Within)
        ->location_source->toBe(LocationSource::Gps)
        ->device_id->toBe(Device::sole()->id);
});

test('the workplace comes from the scanned code, not from the browser', function () {
    $employee = employeeAt();
    $otherWorkplace = Workplace::factory()->create();
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320),
        'type' => 'time_in',
        'workplace_id' => $otherWorkplace->id,
        ...insideLocation($employee->defaultWorkplace),
    ])->assertCreated();

    expect(AttendanceRecord::sole()->workplace_id)->toBe($employee->default_workplace_id);
});

test('a scan unlocks only one submission', function () {
    $employee = employeeAt();
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace)])->assertCreated();

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', ...insideLocation($employee->defaultWorkplace)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

test('an earlier workplace scan cannot close a new time-in until the employee scans again', function () {
    $this->travelTo(now()->setTime(8, 0));
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::ProgramCoordinator]);
    $qr = AccessCode::factory()->permanentFor($employee->defaultWorkplace)->create();
    $location = insideLocation($employee->defaultWorkplace);

    $this->actingAs($employee->user)->postJson(route('attendance.access'), ['code' => $qr->token])->assertOk();
    $earlierTicket = session('dtr.attendance_ticket');
    $this->postJson(route('attendance.access'), ['code' => $qr->token])->assertOk();
    $this->postJson(route('attendance.store'), [
        'type' => 'time_in', 'photo' => fakeSelfie(320, 320), ...$location,
    ])->assertCreated();

    $this->withSession(['dtr.attendance_ticket' => $earlierTicket])->postJson(route('attendance.store'), [
        'type' => 'time_out', 'photo' => fakeSelfie(320, 320), ...$location,
    ])->assertUnprocessable()->assertJsonValidationErrors('code');
    expect(AttendanceRecord::sole()->type)->toBe(AttendanceType::TimeIn);

    $this->postJson(route('attendance.access'), ['code' => $qr->token])->assertOk();
    $this->postJson(route('attendance.store'), [
        'type' => 'time_out', 'photo' => fakeSelfie(320, 320), ...$location,
    ])->assertCreated();
    expect($employee->openTimeIn())->toBeNull();
});

test('the scan ticket expires after the configured minutes', function () {
    $this->travelTo(now()->setTime(8, 0));
    $employee = employeeAt();
    scanWorkplaceCode($this, $employee);
    $this->travel(config('dtr.attendance_ticket_minutes'))->minutes();

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

test('a code revoked after scanning can no longer record attendance', function () {
    $employee = employeeAt();
    $accessCode = scanWorkplaceCode($this, $employee);
    $accessCode->update(['revoked_at' => now()]);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

test('a second time-in is rejected while the first is still open', function () {
    $employee = employeeAt();
    $timeIn = AttendanceRecord::factory()->create(['employee_id' => $employee->id, 'workplace_id' => $employee->default_workplace_id]);
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type');

    expect(AttendanceRecord::pluck('id')->all())->toBe([$timeIn->id]);
});

test('a time-out without an open time-in is rejected', function () {
    $employee = employeeAt();
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', ...insideLocation($employee->defaultWorkplace)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type');

    expect(AttendanceRecord::count())->toBe(0);
});

test('a time-out closes the open time-in, after which a new time-in is allowed', function () {
    $employee = employeeAt();
    $timeIn = AttendanceRecord::factory()->create(['employee_id' => $employee->id, 'workplace_id' => $employee->default_workplace_id]);
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', ...insideLocation($employee->defaultWorkplace)])->assertCreated();

    $timeOut = AttendanceRecord::query()->where('type', AttendanceType::TimeOut)->sole();
    expect($timeOut->paired_time_in_id)->toBe($timeIn->id)
        ->and($employee->openTimeIn())->toBeNull();

    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace)])->assertCreated();
});

test('attendance outside the geofence is accepted and flagged privately', function (UserRole $role) {
    $this->travelTo(now()->setTime(8, 10));
    $employee = employeeAt();
    $employee->user->update(['role' => $role]);
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320),
        'type' => 'time_in',
        'latitude' => $employee->defaultWorkplace->latitude + 0.01,
        'longitude' => $employee->defaultWorkplace->longitude,
        'accuracy' => 8,
    ])
        ->assertCreated()
        ->assertJsonMissingPath('data.geofence_status')
        ->assertJsonMissingPath('data.distance_meters')
        ->assertJsonMissingPath('data.geofence_radius_meters')
        ->assertJsonMissingPath('data.latitude')
        ->assertJsonMissingPath('data.longitude');

    expect(AttendanceRecord::sole())
        ->geofence_status->toBe(GeofenceStatus::Outside)
        ->distance_meters->toBeGreaterThan(1_000);

    $record = AttendanceRecord::sole();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('recent.0.id', $record->id)
        ->missing('recent.0.geofence_status')->missing('recent.0.distance_meters')->missing('recent.0.geofence_radius_meters'));
    $this->get(route('attendance.history'))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.id', $record->id)
        ->missing('records.data.0.geofence_status')->missing('records.data.0.distance_meters')->missing('records.data.0.geofence_radius_meters'));

    $hr = User::factory()->create(['role' => UserRole::HumanResources]);
    $this->actingAs($hr)->get(route('admin.attendance.show', $record))->assertInertia(fn (Assert $page) => $page
        ->where('record.geofence_status', 'outside'));
})->with([UserRole::Employee, UserRole::FieldOfficer, UserRole::ProgramCoordinator]);

test('denied or unavailable location is recorded as unverified', function () {
    $employee = employeeAt();
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', 'location_error' => 'User denied Geolocation'])
        ->assertCreated();

    expect(AttendanceRecord::sole())
        ->geofence_status->toBe(GeofenceStatus::Unverified)
        ->location_source->toBe(LocationSource::None)
        ->latitude->toBeNull()
        ->location_error->toBe('User denied Geolocation');
});

test('simulated coordinates are refused for employee punches', function () {
    $employee = employeeAt();
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace), 'simulated' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('simulated');
});

test('the former simulator setting cannot enable simulated employee punches', function () {
    config(['dtr.location_simulator_enabled' => true]);
    $employee = employeeAt();
    scanWorkplaceCode($this, $employee);

    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace), 'simulated' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('simulated');

    expect(AttendanceRecord::count())->toBe(0);
});

test('administrators and guests cannot record attendance', function () {
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in'])->assertUnauthorized();

    $this->actingAs(User::factory()->humanResources()->create())
        ->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in'])
        ->assertForbidden();
});

test('an earlier workday requires correction and does not block a fresh time-in', function () {
    $employee = employeeAt();
    $arrival = AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'recorded_at' => today()->subDay()->setTime(8, 0),
        'effective_at' => today()->subDay()->setTime(8, 0),
    ]);
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_out', ...insideLocation($employee->defaultWorkplace)])
        ->assertJsonValidationErrors('type');
    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), ['photo' => fakeSelfie(320, 320), 'type' => 'time_in', ...insideLocation($employee->defaultWorkplace)])->assertCreated();

    expect($arrival->timeOut()->exists())->toBeFalse()
        ->and($employee->openTimeIn()->id)->not->toBe($arrival->id);
});
