<?php

use App\Enums\UserRole;
use App\Models\AttendancePhoto;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('a scan stores a watermarked photo privately and authorized reviewers can open it', function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(17, 15));
    $disk = Storage::fake('local');
    $employee = employeeAt();
    $employee->update(['full_name' => 'María dela Cruz']);
    $employee->user->update(['role' => UserRole::FieldOfficer]);
    scanWorkplaceCode($this, $employee);
    $upload = fakeSelfie(640, 480);

    $this->post(route('attendance.store'), [
        ...insideLocation($employee->defaultWorkplace),
        'latitude' => $employee->defaultWorkplace->latitude + 0.001,
        'type' => 'time_in',
        'attendance_time' => '08:00',
        'photo' => $upload,
        'distance_meters' => 0,
        'recorded_at' => '2020-01-01',
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonMissingPath('data.photo');

    $photo = AttendancePhoto::sole();
    $record = $photo->attendanceRecord;
    expect($record->distance_meters)->toBe(111.19)
        ->and($record->recorded_at->toDateString())->toBe('2026-12-16')
        ->and($record->effective_at->format('H:i'))->toBe('08:00');
    $disk->assertExists($photo->storage_path);
    $jpeg = $disk->get($photo->storage_path);
    $image = imagecreatefromstring($jpeg);
    expect($image)->not->toBeFalse();
    expect($photo->sha256)->toBe(hash('sha256', $jpeg))->not->toBe($photo->original_sha256);
    expect(imagesx($image))->toBe(640)->and(imagesy($image))->toBeGreaterThan(480);

    $photoUrl = route('admin.attendance.photo', $record);
    $this->get($photoUrl)->assertForbidden();
    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.attendance.show', $record))
        ->assertInertia(fn (Assert $page) => $page->where('photoUrl', $photoUrl)->missing('record.photo'));
    $response = $this->get($photoUrl)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($response->streamedContent())->toBe($jpeg);
});

test('an interrupted submission can be verified by its owner even after a later punch', function () {
    Storage::fake('local');
    $this->travelTo(now()->setTime(8, 0));
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::ProgramCoordinator]);
    scanWorkplaceCode($this, $employee);
    $reference = session('dtr.attendance_ticket.reference');
    $url = route('attendance.receipt', $reference);
    $this->getJson($url)->assertExactJson(['data' => null]);

    $location = insideLocation($employee->defaultWorkplace);
    $receipt = $this->postJson(route('attendance.store'), [
        'type' => 'time_in', 'reference' => $reference, 'photo' => fakeSelfie(320, 320), ...$location,
    ])->assertCreated()->json('data.transaction_number');

    scanWorkplaceCode($this, $employee);
    $this->postJson(route('attendance.store'), [
        'type' => 'time_out', 'reference' => $reference, 'photo' => fakeSelfie(320, 320), ...$location,
    ])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson(route('attendance.store'), [
        'type' => 'time_out', 'photo' => fakeSelfie(320, 320), ...$location,
    ])->assertCreated();

    $this->getJson($url)->assertOk()->assertJsonPath('data.transaction_number', $receipt)
        ->assertJsonPath('data.type', 'time_in')->assertJsonMissingPath('data.geofence_status')
        ->assertJsonMissingPath('data.distance_meters')->assertJsonMissingPath('data.photo');
    expect($employee->attendanceRecords()->count())->toBe(2);
    $this->actingAs(employeeAt()->user)->getJson($url)->assertExactJson(['data' => null]);
});

test('missing or invalid photos leave the punch unrecorded and allow a retry', function () {
    $disk = Storage::fake('local');
    $employee = employeeAt();
    scanWorkplaceCode($this, $employee);
    $url = route('attendance.store');
    $punch = ['type' => 'time_in', ...insideLocation($employee->defaultWorkplace)];

    $this->postJson($url, $punch)->assertUnprocessable()
        ->assertJsonValidationErrors(['photo' => 'Take a photo to record attendance.']);
    $this->postJson($url, $punch + ['photo' => UploadedFile::fake()->create('invalid.txt')])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');

    $this->assertDatabaseCount('attendance_records', 0);
    $this->assertDatabaseCount('attendance_photos', 0);
    expect($disk->allFiles())->toBe([]);
    $this->postJson($url, $punch + ['photo' => fakeSelfie(320, 320)])->assertCreated();
});

test('storage failure rolls back the attendance record and its photo metadata', function () {
    $employee = employeeAt();
    scanWorkplaceCode($this, $employee);
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->once()->andReturn(false);
    $disk->shouldReceive('delete')->once()->andReturn(true);
    Storage::shouldReceive('disk')->with('local')->andReturn($disk);

    $this->postJson(route('attendance.store'), [
        'type' => 'time_in',
        ...insideLocation($employee->defaultWorkplace),
        'photo' => fakeSelfie(320, 320),
    ])->assertInternalServerError();

    $this->assertDatabaseCount('attendance_records', 0);
    $this->assertDatabaseCount('attendance_photos', 0);
});
