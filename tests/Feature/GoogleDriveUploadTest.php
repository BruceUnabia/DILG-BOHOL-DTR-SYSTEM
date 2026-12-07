<?php

/*
 * These tests run the real upload job against an in-memory DriveApi fake. They prove the
 * application's folder organisation, verification and failure handling, NOT that a real file
 * reached Google Drive. The real-API proof is tests/Integration/RealGoogleDriveUploadTest.php.
 */

use App\Enums\PhotoUploadStatus;
use App\Jobs\UploadAttendancePhotoToDrive;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\GoogleDriveConnection;
use App\Models\User;
use App\Services\GoogleDrive\DriveApi;
use App\Services\GoogleDrive\GoogleDriveException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fakes\FakeDriveApi;

/**
 * A stored, processed photo for a time-out recorded on 20 November 2026.
 */
function storedPhoto(string $employeeCode = 'EMP-001'): AttendancePhoto
{
    $employee = employeeAt();
    $employee->update(['employee_code' => $employeeCode]);

    $timeOut = AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'type' => 'time_out',
        'recorded_at' => '2026-11-20 17:00:00',
        'effective_at' => '2026-11-20 17:00:00',
    ]);

    $contents = 'jpeg-bytes-for-'.$timeOut->transaction_number;
    Storage::disk('local')->put('attendance-photos/'.$timeOut->id.'.jpg', $contents);

    $photo = AttendancePhoto::factory()->create([
        'attendance_record_id' => $timeOut->id,
        'employee_id' => $employee->id,
        'storage_path' => 'attendance-photos/'.$timeOut->id.'.jpg',
        'processed_filename' => $timeOut->transaction_number.'_TIME-OUT.jpg',
        'sha256' => hash('sha256', $contents),
    ]);

    return $photo;
}

/**
 * Run one attempt the way a queue worker does between retries. (The sync queue driver would
 * call failed() after the first exception, hiding the retryable state.)
 */
function attemptUpload(AttendancePhoto $photo): void
{
    app()->call([new UploadAttendancePhotoToDrive($photo), 'handle']);
}

function fakeDrive(): FakeDriveApi
{
    $drive = new FakeDriveApi;
    app()->instance(DriveApi::class, $drive);
    GoogleDriveConnection::create(['refresh_token' => 'test-token', 'connected_at' => now(), 'account_email' => 'fake-drive@example.com']);

    return $drive;
}

test('the job uploads into DTR_Verification_Photos/YEAR/MONTH/EMPLOYEE and saves the Drive file ID', function () {
    Storage::fake('local');
    $drive = fakeDrive();
    $photo = storedPhoto('EMP-001');

    UploadAttendancePhotoToDrive::dispatchSync($photo);

    $photo->refresh();
    $driveFile = $drive->files[$photo->drive_file_id];

    expect($photo)
        ->upload_status->toBe(PhotoUploadStatus::Uploaded)
        ->drive_folder_path->toBe('DTR_Verification_Photos/2026/November/EMP-001')
        ->upload_attempts->toBe(1)
        ->last_upload_error->toBeNull()
        ->and($photo->uploaded_at)->not->toBeNull()
        ->and($drive->pathOf($photo->drive_folder_id))->toBe('DTR_Verification_Photos/2026/November/EMP-001')
        ->and($driveFile['name'])->toBe($photo->processed_filename)
        ->and($driveFile['parent'])->toBe($photo->drive_folder_id)
        ->and($driveFile['contents'])->toBe(Storage::disk('local')->get($photo->storage_path));
});

test('existing folders are reused instead of duplicated', function () {
    Storage::fake('local');
    $drive = fakeDrive();
    $first = storedPhoto('EMP-001');
    UploadAttendancePhotoToDrive::dispatchSync($first);
    $foldersAfterFirstUpload = $drive->createFolderCalls;

    $second = AttendancePhoto::factory()->create([
        'attendance_record_id' => AttendanceRecord::factory()->create([
            'employee_id' => $first->employee_id,
            'workplace_id' => $first->attendanceRecord->workplace_id,
            'type' => 'time_out',
            'recorded_at' => '2026-11-21 17:00:00',
        ])->id,
        'storage_path' => $first->storage_path,
    ]);
    UploadAttendancePhotoToDrive::dispatchSync($second);

    expect($foldersAfterFirstUpload)->toBe(4)
        ->and($drive->createFolderCalls)->toBe(4)
        ->and($second->fresh()->drive_folder_id)->toBe($first->fresh()->drive_folder_id);
});

test('an upload whose checksum does not match is not marked as uploaded', function () {
    Storage::fake('local');
    $drive = fakeDrive();
    $drive->corruptChecksum = str_repeat('0', 32);
    $photo = storedPhoto();

    expect(fn () => attemptUpload($photo))->toThrow(GoogleDriveException::class);

    expect($photo->fresh())
        ->upload_status->toBe(PhotoUploadStatus::AwaitingUpload)
        ->drive_file_id->toBeNull()
        ->last_upload_error->toContain('MD5');
});

test('a transient failure keeps the photo retryable and records the error', function () {
    Storage::fake('local');
    $drive = fakeDrive();
    $drive->failUploadsWith = 'cURL error 28: Operation timed out';
    $photo = storedPhoto();

    expect(fn () => attemptUpload($photo))->toThrow(RuntimeException::class);

    expect($photo->fresh())
        ->upload_status->toBe(PhotoUploadStatus::AwaitingUpload)
        ->upload_attempts->toBe(1)
        ->last_upload_error->toBe('cURL error 28: Operation timed out');
});

test('a permanent failure marks the photo failed without touching the attendance record', function () {
    Storage::fake('local');
    $drive = fakeDrive();
    $drive->failUploadsWith = 'Drive is down';
    $photo = storedPhoto();
    $attendanceBefore = $photo->attendanceRecord->fresh()->toArray();

    (new UploadAttendancePhotoToDrive($photo))->failed(new RuntimeException('Drive is down'));

    expect($photo->fresh())
        ->upload_status->toBe(PhotoUploadStatus::Failed)
        ->last_upload_error->toBe('Drive is down')
        ->and($photo->attendanceRecord->fresh()->toArray())->toBe($attendanceBefore);
});

test('without a connected Google account the job fails immediately with an actionable message', function () {
    Storage::fake('local');
    config([
        'services.google_drive.client_id' => 'id',
        'services.google_drive.client_secret' => 'secret',
        'services.google_drive.redirect_uri' => 'http://localhost/admin/google-drive/callback',
        'services.google_drive.refresh_token' => null,
    ]);
    $photo = storedPhoto();

    UploadAttendancePhotoToDrive::dispatchSync($photo);

    expect($photo->fresh())
        ->upload_status->toBe(PhotoUploadStatus::Failed)
        ->last_upload_error->toContain('No Google account is connected');
});

test('an administrator can retry a failed upload', function () {
    Queue::fake([UploadAttendancePhotoToDrive::class]);
    $photo = AttendancePhoto::factory()->failed()->create();

    $this->actingAs(User::factory()->humanResources()->create())
        ->post(route('admin.photos.retry', $photo))
        ->assertRedirect();

    expect($photo->fresh())
        ->upload_status->toBe(PhotoUploadStatus::AwaitingUpload)
        ->last_upload_error->toBeNull();
    Queue::assertPushed(UploadAttendancePhotoToDrive::class, fn ($job) => $job->photo->is($photo));
});

test('administrators view an uploaded photo by downloading it from Drive', function () {
    Storage::fake('local');
    $drive = fakeDrive();
    $photo = storedPhoto();
    UploadAttendancePhotoToDrive::dispatchSync($photo);

    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.photos.image', $photo))
        ->assertOk()
        ->assertHeader('X-Photo-Source', 'google-drive')
        ->assertHeader('Content-Type', 'image/jpeg');

    expect($drive->downloadFile((string) $photo->fresh()->drive_file_id))->toBe(Storage::disk('local')->get($photo->storage_path));
});

test('employees cannot view photos through the admin route or retry uploads', function () {
    $photo = AttendancePhoto::factory()->failed()->create();
    $employee = employeeAt();

    $this->actingAs($employee->user)->get(route('admin.photos.image', $photo))->assertForbidden();
    $this->actingAs($employee->user)->post(route('admin.photos.retry', $photo))->assertForbidden();
});
