<?php

namespace App\Console\Commands;

use App\Enums\PhotoUploadStatus;
use App\Jobs\UploadAttendancePhotoToDrive;
use App\Models\AttendancePhoto;
use App\Services\GoogleDrive\GoogleDriveConnector;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The weekly transfer: verification photos are kept in local storage when they are taken, and
 * this command queues every one that is not on Google Drive yet. A queue worker performs the uploads.
 */
#[Signature('photos:transfer-to-drive {--include-failed : Also queue photos whose earlier transfer failed permanently}')]
#[Description('Queue every verification photo that is not on Google Drive yet for upload')]
class TransferPhotosToDrive extends Command
{
    public function handle(GoogleDriveConnector $connector): int
    {
        if (! $connector->isConnected()) {
            $this->error('No Google account is connected. Connect one on the admin Google Drive page; photos stay in local storage until then.');

            return self::FAILURE;
        }

        $statuses = [PhotoUploadStatus::AwaitingUpload];

        if ($this->option('include-failed')) {
            $statuses[] = PhotoUploadStatus::Failed;
        }

        $queuedCount = 0;

        AttendancePhoto::query()
            ->whereIn('upload_status', $statuses)
            ->lazyById()
            ->each(function (AttendancePhoto $photo) use (&$queuedCount): void {
                if ($photo->upload_status === PhotoUploadStatus::Failed) {
                    $photo->forceFill([
                        'upload_status' => PhotoUploadStatus::AwaitingUpload,
                        'last_upload_error' => null,
                    ])->save();
                }

                UploadAttendancePhotoToDrive::dispatch($photo);
                $queuedCount++;
            });

        $this->info("Queued {$queuedCount} photo(s) for transfer to Google Drive.");

        return self::SUCCESS;
    }
}
