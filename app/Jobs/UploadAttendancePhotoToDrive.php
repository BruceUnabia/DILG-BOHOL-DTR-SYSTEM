<?php

namespace App\Jobs;

use App\Enums\PhotoUploadStatus;
use App\Models\AttendancePhoto;
use App\Services\GoogleDrive\DriveApi;
use App\Services\GoogleDrive\DriveFolderResolver;
use App\Services\GoogleDrive\GoogleDriveException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Uploads a processed verification photo to Google Drive.
 *
 * The attendance record was committed before this job was queued, so nothing that happens
 * here (including permanent failure) can undo the attendance transaction.
 */
class UploadAttendancePhotoToDrive implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 5;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 120;

    /**
     * Seconds to wait before each retry.
     *
     * @var list<int>
     */
    public array $backoff = [30, 120, 300, 900];

    public function __construct(public AttendancePhoto $photo) {}

    public function uniqueId(): string
    {
        return (string) $this->photo->id;
    }

    public function handle(DriveApi $drive, DriveFolderResolver $folders): void
    {
        $photo = $this->photo->fresh() ?? $this->photo;

        if ($photo->isUploaded()) {
            return;
        }

        $photo->forceFill([
            'upload_status' => PhotoUploadStatus::Uploading,
            'upload_attempts' => $photo->upload_attempts + 1,
            'last_upload_attempt_at' => now(),
        ])->save();

        try {
            $disk = Storage::disk(config('dtr.photos.disk'));

            if (! $disk->exists($photo->storage_path)) {
                $this->fail(new GoogleDriveException('The processed photo is missing from local storage: '.$photo->storage_path));

                return;
            }

            $contents = (string) $disk->get($photo->storage_path);
            $folder = $folders->folderFor($photo->attendanceRecord);

            $uploaded = $drive->uploadFile($contents, $photo->processed_filename, $photo->mime_type, $folder['id']);

            $this->verify($uploaded->id, $uploaded->md5Checksum, $uploaded->parents, $contents, $folder['id']);

            $photo->forceFill([
                'upload_status' => PhotoUploadStatus::Uploaded,
                'drive_file_id' => $uploaded->id,
                'drive_folder_id' => $folder['id'],
                'drive_folder_path' => $folder['path'],
                'drive_web_view_link' => $uploaded->webViewLink,
                'drive_md5_checksum' => $uploaded->md5Checksum,
                'uploaded_at' => now(),
                'last_upload_error' => null,
            ])->save();

            Log::info('Verification photo uploaded to Google Drive.', [
                'photo_id' => $photo->id,
                'drive_file_id' => $uploaded->id,
                'folder' => $folder['path'],
            ]);
        } catch (GoogleDriveException $exception) {
            $this->recordError($photo, $exception);

            if (! $exception->retryable) {
                $this->fail($exception);

                return;
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->recordError($photo, $exception);

            throw $exception;
        }
    }

    /**
     * Mark the photo as failed once every retry has been used. Administrators can retry it manually.
     */
    public function failed(?Throwable $exception): void
    {
        $this->photo->refresh()->forceFill([
            'upload_status' => PhotoUploadStatus::Failed,
            'last_upload_error' => Str::limit($exception?->getMessage() ?? 'Unknown error', 1000),
        ])->save();

        Log::error('Verification photo upload to Google Drive failed permanently.', [
            'photo_id' => $this->photo->id,
            'error' => $exception?->getMessage(),
        ]);
    }

    /**
     * Only accept the upload when Drive's own response proves it stored the exact bytes we sent.
     *
     * @param  list<string>  $parents
     */
    private function verify(string $fileId, ?string $md5Checksum, array $parents, string $contents, string $folderId): void
    {
        if ($fileId === '') {
            throw GoogleDriveException::verificationFailed('Drive did not return a file ID.');
        }

        if ($md5Checksum === null || ! hash_equals(md5($contents), $md5Checksum)) {
            throw GoogleDriveException::verificationFailed('The MD5 checksum reported by Drive does not match the local file.');
        }

        if (! in_array($folderId, $parents, true)) {
            throw GoogleDriveException::verificationFailed('Drive placed the file in an unexpected folder.');
        }
    }

    private function recordError(AttendancePhoto $photo, Throwable $exception): void
    {
        $photo->forceFill([
            'upload_status' => PhotoUploadStatus::AwaitingUpload,
            'last_upload_error' => Str::limit($exception->getMessage(), 1000),
        ])->save();

        Log::warning('Verification photo upload attempt failed.', [
            'photo_id' => $photo->id,
            'attempt' => $photo->upload_attempts,
            'error' => $exception->getMessage(),
        ]);
    }
}
