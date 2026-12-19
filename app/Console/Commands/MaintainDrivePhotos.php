<?php

namespace App\Console\Commands;

use App\Models\AttendancePhoto;
use App\Models\GoogleDriveConnection;
use App\Services\GoogleDrive\DriveArchive;
use App\Services\GoogleDrive\DriveAuthorization;
use App\Services\GoogleDrive\DriveException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('photos:maintain-drive')]
#[Description('Refresh Drive capacity and recheck archived photos before local cleanup')]
class MaintainDrivePhotos extends Command
{
    public function handle(DriveAuthorization $authorization, DriveArchive $archive): int
    {
        $account = GoogleDriveConnection::department();
        if (! $account?->ready() || ! $account->root_folder_id) {
            return self::SUCCESS;
        }
        try {
            $authorization->refreshQuota($account);
            $authorization->checkFolder($account, $account->root_folder_id);
        } catch (DriveException $error) {
            $authorization->pause($account, $error);
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        if (! $account->enabled_at || ! config('services.google_drive.cleanup')) {
            return self::SUCCESS;
        }

        $photos = AttendancePhoto::query()->captures()->where('drive_connection_id', $account->id)
            ->whereNull('local_deleted_at')->where('verified_at', '<=', now()->subDays(DriveArchive::RECOVERY_DAYS));
        $failed = false;
        foreach ($photos->lazyById(100) as $photo) {
            if (! $account->refresh()->ready() || ! $account->enabled_at) {
                return self::FAILURE;
            }
            if (! $archive->cleanup($photo, $account)) {
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
