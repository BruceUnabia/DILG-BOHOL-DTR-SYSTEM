<?php

namespace App\Jobs;

use App\Models\AttendancePhoto;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Allows already queued uploads to finish without transferring archived photos. */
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

    public function handle(): void {}
}
