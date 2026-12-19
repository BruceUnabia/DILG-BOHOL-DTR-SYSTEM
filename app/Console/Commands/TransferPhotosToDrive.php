<?php

namespace App\Console\Commands;

use App\Models\AttendancePhoto;
use App\Models\GoogleDriveConnection;
use App\Services\GoogleDrive\DriveException;
use App\Services\GoogleDrive\PhotoTransfers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('photos:transfer-to-drive {--scheduled} {--retry} {--inventory}')]
#[Description('Inventory or queue private attendance captures on the drive queue')]
class TransferPhotosToDrive extends Command
{
    public function handle(PhotoTransfers $transfers): int
    {
        if ($this->option('inventory')) {
            $current = AttendancePhoto::query()->captures();
            $this->info('Excluded legacy rows: '.(AttendancePhoto::count() - (clone $current)->count()));
            $this->info('Verified captures: '.(clone $current)->whereNotNull('verified_at')->count());
            foreach ($current->selectRaw('upload_status, count(*) as total')->groupBy('upload_status')->get() as $row) {
                $this->line($row->upload_status->label().': '.$row->getAttribute('total'));
            }

            return self::SUCCESS;
        }
        $scheduled = $this->option('scheduled');
        if ($scheduled && ! GoogleDriveConnection::department()?->enabled_at) {
            return self::SUCCESS;
        }
        try {
            $count = $transfers->start($scheduled ? 'scheduled' : ($this->option('retry') ? 'retry' : 'manual'));
            $this->info("Queued $count captures.");

            return self::SUCCESS;
        } catch (DriveException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
