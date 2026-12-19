<?php

namespace App\Jobs;

use App\Models\AttendancePhoto;
use App\Models\GoogleDriveConnection;
use App\Services\GoogleDrive\DriveArchive;
use App\Services\GoogleDrive\DriveAuthorization;
use App\Services\GoogleDrive\DriveException;
use App\Services\GoogleDrive\PhotoTransfers;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class UploadAttendancePhotoToDrive implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 75;

    public int $uniqueFor = 7200;

    /** @var list<int> */
    public array $backoff = [30, 120, 300, 900];

    public function __construct(public AttendancePhoto $photo, public ?int $itemId = null) {}

    public function uniqueId(): string
    {
        return $this->photo->id.':'.($this->itemId ?? 'retired');
    }

    public function handle(DriveArchive $archive, PhotoTransfers $transfers, DriveAuthorization $authorization): void
    {
        if (! isset($this->itemId)) {
            return;
        }
        $item = DB::table('photo_transfer_items')->where('id', $this->itemId)
            ->where('photo_id', $this->photo->id)->where('status', 'queued');
        if (! $item->increment('attempts', 1, ['updated_at' => now()])) {
            return;
        }
        $photo = $this->photo->refresh();
        $connection = GoogleDriveConnection::department();
        if (! $connection || ! $connection->ready()) {
            $transfers->finish($this->itemId, 'Drive is paused. Test the connection before retrying.');

            return;
        }
        $photo->increment('upload_attempts', 1, ['last_upload_attempt_at' => now()]);
        try {
            $archive->upload($photo, $connection);
        } catch (DriveException $error) {
            $authorization->pause($connection, $error);
            if ($error->retryable) {
                throw $error;
            }
            $transfers->finish($this->itemId, $error->getMessage(), $error->reason);

            return;
        }

        $transfers->finish($this->itemId);
    }

    public function failed(?Throwable $exception): void
    {
        if (isset($this->itemId)) {
            app(PhotoTransfers::class)->finish($this->itemId, $exception instanceof DriveException ? $exception->getMessage() : null);
        }
    }
}
