<?php

namespace App\Services\GoogleDrive;

use App\Enums\PhotoUploadStatus;
use App\Jobs\UploadAttendancePhotoToDrive;
use App\Models\AttendancePhoto;
use App\Models\AuditLog;
use App\Models\GoogleDriveConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class PhotoTransfers
{
    /**
     * @param  array{date_from?:string|null,date_to?:string|null,employee_id?:int|string|null,workplace_id?:int|string|null}  $filters
     */
    public function start(string $trigger, ?User $actor = null, array $filters = []): int
    {
        $connection = GoogleDriveConnection::department();
        if (! $connection || ! $connection->ready() || ($trigger === 'scheduled' && ! $connection->enabled_at)) {
            throw new DriveException('Connect and test Google Drive before starting a transfer.');
        }

        $candidates = AttendancePhoto::query()->captures()
            ->whereNull('verified_at')->whereNull('local_deleted_at')
            ->where('upload_status', $trigger === 'retry' ? PhotoUploadStatus::Failed : PhotoUploadStatus::AwaitingUpload)
            ->where(fn (Builder $query) => $query->where('drive_connection_id', $connection->id)
                ->orWhere(fn (Builder $fresh) => $fresh->whereNull('drive_connection_id')->whereNull('drive_file_id')))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('employee_id', $id))
            ->whereHas('attendanceRecord', function (Builder $records) use ($filters): void {
                $records->when($filters['workplace_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('workplace_id', $id))
                    ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('recorded_at', '>=', $date))
                    ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('recorded_at', '<=', $date));
            });

        return DB::transaction(function () use ($connection, $candidates, $actor, $trigger): int {
            $batch = DB::table('photo_transfer_batches')->insertGetId([
                'initiated_by' => $actor?->id, 'drive_connection_id' => $connection->id,
                'trigger_type' => $trigger, 'started_at' => now(),
            ]);
            $count = 0;
            foreach ($candidates->lockForUpdate()->lazyById(100) as $photo) {
                if (! $photo->isCapture()) {
                    continue;
                }
                $photo->forceFill(['upload_status' => PhotoUploadStatus::Uploading, 'drive_connection_id' => $connection->id, 'last_upload_error' => null])->save();
                $item = DB::table('photo_transfer_items')->insertGetId([
                    'photo_id' => $photo->id, 'batch_id' => $batch,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                UploadAttendancePhotoToDrive::dispatch($photo, $item)->onConnection('database')->onQueue('drive');
                $count++;
            }

            if ($count === 0) {
                DB::table('photo_transfer_batches')->where('id', $batch)->update(['finished_at' => now()]);
            }
            AuditLog::record('drive.transfer_started', newValues: ['batch_id' => $batch, 'photos' => $count, 'trigger' => $trigger], actor: $actor);

            return $count;
        }, 3);
    }

    public function finish(int $id, ?string $error = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($id, $error, $reason): void {
            $item = DB::table('photo_transfer_items')->where('id', $id)->where('status', 'queued')->lockForUpdate()->first();
            if (! $item) {
                return;
            }
            $photo = AttendancePhoto::query()->whereKey($item->photo_id)->lockForUpdate()->firstOrFail();
            $success = $photo->isUploaded();
            if (! $success) {
                $photo->forceFill([
                    'upload_status' => PhotoUploadStatus::Failed,
                    'last_upload_error' => $error ?? 'Transfer interrupted. Retry this photo.',
                    'remote_status' => in_array($reason, ['local_missing', 'mismatch'], true) ? $reason : 'inaccessible',
                ])->save();
                AuditLog::record('photo.transfer_failed', $photo, newValues: ['batch_id' => $item->batch_id, 'reason' => $reason]);
            }
            DB::table('photo_transfer_items')->where('id', $id)->update([
                'status' => $success ? 'uploaded' : 'failed', 'bytes' => $success ? $photo->file_size : 0,
                'error' => $success ? null : $photo->last_upload_error, 'updated_at' => now(),
            ]);
            DB::table('photo_transfer_batches')->where('id', $item->batch_id)->lockForUpdate()->first();
            if (! DB::table('photo_transfer_items')->where('batch_id', $item->batch_id)->where('status', 'queued')->exists()) {
                DB::table('photo_transfer_batches')->where('id', $item->batch_id)->update(['finished_at' => now()]);
            }
        }, 3);
    }
}
