<?php

use App\Enums\AttendanceType;
use App\Enums\PhotoUploadStatus;
use App\Jobs\UploadAttendancePhotoToDrive;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\Photos\VerificationPhotoProcessor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;

/**
 * A completed time-in / time-out pair for the employee.
 */
function timeOutFor(Employee $employee): AttendanceRecord
{
    $timeIn = AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'recorded_at' => now()->subHours(8),
        'effective_at' => now()->subHours(8),
    ]);

    return AttendanceRecord::factory()->timeOutFor($timeIn)->create();
}

test('a selfie after time-out is watermarked and stored privately until the weekly Drive transfer', function () {
    Storage::fake('local');
    Queue::fake([UploadAttendancePhotoToDrive::class]);
    $employee = employeeAt();
    $timeOut = timeOutFor($employee);

    $this->actingAs($employee->user)
        ->post(route('attendance.photo.store', $timeOut), ['photo' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.upload_status', 'awaiting_upload')
        ->assertJsonPath('data.processed_filename', $timeOut->transaction_number.'_TIME-OUT.jpg');

    $photo = AttendancePhoto::sole();
    $stored = Storage::disk('local')->get($photo->storage_path);

    expect($photo)
        ->attendance_record_id->toBe($timeOut->id)
        ->employee_id->toBe($employee->id)
        ->mime_type->toBe('image/jpeg')
        ->sha256->toBe(hash('sha256', $stored))
        ->file_size->toBe(strlen($stored))
        ->upload_status->toBe(PhotoUploadStatus::AwaitingUpload)
        ->and($photo->received_at)->not->toBeNull();

    expect(str_starts_with($photo->storage_path, 'attendance-photos/'))->toBeTrue();
    Queue::assertNotPushed(UploadAttendancePhotoToDrive::class);
});

test('the watermark is drawn into the image pixels', function () {
    Storage::fake('local');
    $employee = employeeAt();
    $timeOut = timeOutFor($employee);

    // A plain white source image: any dark pixels in the bottom band must come from the watermark.
    $white = ImageManager::usingDriver(GdDriver::class)->createImage(800, 1000)->fill('#ffffff');
    $upload = UploadedFile::fake()->createWithContent('white.jpg', (string) $white->encodeUsingMediaType('image/jpeg'));

    $photo = app(VerificationPhotoProcessor::class)->process($upload, $timeOut);
    $processed = ImageManager::usingDriver(GdDriver::class)->decodeBinary(Storage::disk('local')->get($photo->storage_path));

    $top = $processed->colorAt(5, 5)->toHex();
    $bottomBand = $processed->colorAt(5, $processed->height() - 5)->toHex();

    expect($top)->toBe('ffffff')
        ->and($bottomBand)->not->toBe('ffffff');
})->skip(fn () => ! function_exists('imagettftext'), 'GD FreeType support is required.');

test('the watermark text uses server values for every timestamp', function () {
    $this->travelTo(now()->setTime(17, 5, 0));
    $employee = employeeAt();
    $timeOut = timeOutFor($employee);
    $receivedAt = now()->addMinutes(3);

    $lines = app(VerificationPhotoProcessor::class)->watermarkLines($timeOut->load(['employee', 'workplace']), $receivedAt);

    expect($lines)->toContain('DTR VERIFICATION')
        ->toContain('Transaction: '.$timeOut->transaction_number)
        ->toContain('Transaction Type: TIME-OUT')
        ->toContain('Attendance Time: '.$timeOut->recorded_at->format('Y-m-d h:i:s A T'))
        ->toContain('Photo Received: '.$receivedAt->format('Y-m-d h:i:s A T'))
        ->toContain('Workplace: '.$employee->defaultWorkplace->name);
});

test('invalid uploads are rejected', function (string $case) {
    Storage::fake('local');
    Queue::fake([UploadAttendancePhotoToDrive::class]);
    $employee = employeeAt();
    $timeOut = timeOutFor($employee);

    $upload = match ($case) {
        'text file renamed to .jpg' => UploadedFile::fake()->createWithContent('selfie.jpg', 'not an image at all'),
        'too small' => fakeSelfie(100, 100),
        'too large in bytes' => UploadedFile::fake()->image('big.jpg', 1000, 1000)->size(6000),
        'pdf' => UploadedFile::fake()->create('selfie.pdf', 100, 'application/pdf'),
    };

    $this->actingAs($employee->user)
        ->post(route('attendance.photo.store', $timeOut), ['photo' => $upload], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');

    expect(AttendancePhoto::count())->toBe(0);
    Queue::assertNotPushed(UploadAttendancePhotoToDrive::class);
})->with(['text file renamed to .jpg', 'too small', 'too large in bytes', 'pdf']);

test('a photo cannot be attached to a time-in', function () {
    Storage::fake('local');
    $employee = employeeAt();
    $timeIn = AttendanceRecord::factory()->create(['employee_id' => $employee->id, 'workplace_id' => $employee->default_workplace_id]);

    $this->actingAs($employee->user)
        ->post(route('attendance.photo.store', $timeIn), ['photo' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertUnprocessable();

    expect($timeIn->type)->toBe(AttendanceType::TimeIn)
        ->and(AttendancePhoto::count())->toBe(0);
});

test('only one photo can be attached to a time-out', function () {
    Storage::fake('local');
    Queue::fake([UploadAttendancePhotoToDrive::class]);
    $employee = employeeAt();
    $timeOut = timeOutFor($employee);

    $this->actingAs($employee->user)
        ->post(route('attendance.photo.store', $timeOut), ['photo' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertCreated();

    $this->post(route('attendance.photo.store', $timeOut), ['photo' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertUnprocessable();

    expect(AttendancePhoto::count())->toBe(1);
});

test('an employee cannot attach a photo to another employee\'s time-out', function () {
    Storage::fake('local');
    $owner = employeeAt();
    $intruder = employeeAt($owner->defaultWorkplace);
    $timeOut = timeOutFor($owner);

    $this->actingAs($intruder->user)
        ->post(route('attendance.photo.store', $timeOut), ['photo' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertForbidden();

    expect(AttendancePhoto::count())->toBe(0);
});

test('each photo belongs to exactly one attendance transaction', function () {
    $photo = AttendancePhoto::factory()->create();

    expect($photo->attendanceRecord->photo->is($photo))->toBeTrue()
        ->and($photo->employee_id)->toBe($photo->attendanceRecord->employee_id);

    expect(fn () => AttendancePhoto::factory()->create(['attendance_record_id' => $photo->attendance_record_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});
