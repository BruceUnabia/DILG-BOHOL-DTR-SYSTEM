<?php

use App\Enums\PhotoUploadStatus;
use App\Jobs\UploadAttendancePhotoToDrive;
use App\Models\AttendancePhoto;
use App\Models\GoogleDriveConnection;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake([UploadAttendancePhotoToDrive::class]);
});

function connectGoogleDrive(): void
{
    GoogleDriveConnection::create(['refresh_token' => 'test-token', 'connected_at' => now(), 'account_email' => 'fake-drive@example.com']);
}

test('the weekly transfer queues only photos awaiting upload', function () {
    connectGoogleDrive();
    $awaiting = AttendancePhoto::factory()->count(2)->create();
    AttendancePhoto::factory()->create(['upload_status' => PhotoUploadStatus::Uploaded, 'drive_file_id' => 'drive-file']);
    $failed = AttendancePhoto::factory()->failed()->create();

    $this->artisan('photos:transfer-to-drive')
        ->expectsOutput('Queued 2 photo(s) for transfer to Google Drive.')
        ->assertSuccessful();

    Queue::assertPushed(UploadAttendancePhotoToDrive::class, 2);
    $awaiting->each(fn (AttendancePhoto $photo) => Queue::assertPushed(UploadAttendancePhotoToDrive::class, fn ($job) => $job->photo->is($photo)));
    expect($failed->fresh()->upload_status)->toBe(PhotoUploadStatus::Failed);
});

test('the include-failed option re-queues permanently failed photos', function () {
    connectGoogleDrive();
    $failed = AttendancePhoto::factory()->failed()->create();

    $this->artisan('photos:transfer-to-drive', ['--include-failed' => true])->assertSuccessful();

    Queue::assertPushed(UploadAttendancePhotoToDrive::class, fn ($job) => $job->photo->is($failed));
    expect($failed->fresh())
        ->upload_status->toBe(PhotoUploadStatus::AwaitingUpload)
        ->last_upload_error->toBeNull();
});

test('nothing is queued while no Google account is connected', function () {
    config(['services.google_drive.refresh_token' => null]);
    $photo = AttendancePhoto::factory()->create();

    $this->artisan('photos:transfer-to-drive')->assertFailed();

    Queue::assertNothingPushed();
    expect($photo->fresh()->upload_status)->toBe(PhotoUploadStatus::AwaitingUpload);
});

test('the transfer is scheduled weekly', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('photos:transfer-to-drive')
        ->assertSuccessful();
});
