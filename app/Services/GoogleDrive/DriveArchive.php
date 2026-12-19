<?php

namespace App\Services\GoogleDrive;

use App\Enums\PhotoUploadStatus;
use App\Models\AttendancePhoto;
use App\Models\AuditLog;
use App\Models\GoogleDriveConnection;
use App\Models\GoogleDriveFolder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DriveArchive
{
    public const RECOVERY_DAYS = 7;

    public function __construct(private DriveClient $client, private DriveAuthorization $authorization) {}

    public function upload(AttendancePhoto $photo, GoogleDriveConnection $connection): void
    {
        if (! $photo->isCapture() || $photo->local_deleted_at || ! $connection->ready()
            || $photo->drive_connection_id !== $connection->id || $photo->employee_id !== $photo->attendanceRecord->employee_id) {
            throw new DriveException('This photo or connection is not eligible for transfer.');
        }
        if ($photo->isUploaded()) {
            return;
        }

        $content = $this->local($photo);
        if ($content === null) {
            throw new DriveException('The private capture is missing or damaged.', 'local_missing');
        }

        $record = $photo->attendanceRecord;
        $date = $record->recorded_at->copy()->setTimezone('Asia/Manila');
        $parent = $connection->root_folder_id ?? throw new DriveException('Missing root folder.');
        $this->authorization->checkFolder($connection, $parent);
        $parts = $photo->drive_folder_path
            ? array_slice(explode('/', $photo->drive_folder_path), 1)
            : [$date->format('Y'), $date->format('m-F'), Str::replace(['/', '\\'], '-', $photo->employee->employee_code)];

        foreach ($parts as $name) {
            $parent = $this->folder($connection, $parent, $name);
        }
        if ($photo->drive_folder_id !== null && $photo->drive_folder_id !== $parent) {
            throw new DriveException('The destination folder changed. Review the archive.', 'privacy');
        }

        $id = $photo->drive_file_id ?? $this->client->generateId($connection);
        $photo->forceFill([
            'drive_file_id' => $id, 'drive_folder_id' => $parent,
            'drive_folder_path' => DriveAuthorization::ROOT.'/'.implode('/', $parts),
        ])->save();

        $name = sprintf('%s_%s_%s.jpg', $date->format('Y-m-d_Hi'), $record->type->label(), $record->transaction_number);
        $this->client->upload($connection, $id, $parent, $name, $content);
        $metadata = $this->verifiedMetadata($photo, $connection);
        if (! isset($metadata['sha256Checksum'])) {
            $this->verifiedDownload($photo, $connection);
        }
        $photo->forceFill([
            'upload_status' => PhotoUploadStatus::Uploaded, 'uploaded_at' => now(),
            'verified_at' => now(), 'last_remote_check_at' => now(), 'remote_status' => 'available',
            'drive_sha256_checksum' => $photo->sha256, 'drive_md5_checksum' => $metadata['md5Checksum'] ?? null,
            'last_upload_error' => null,
        ])->save();
        AuditLog::record('photo.uploaded', $photo, workplaceId: $record->workplace_id);
    }

    private function folder(GoogleDriveConnection $account, string $parent, string $name): string
    {
        $key = ['parent_drive_id' => $parent, 'name' => $name];

        return Cache::lock('drive:folder:'.hash('sha256', $parent.'/'.$name), 45)->block(6, function () use ($key, $parent, $name, $account): string {
            $known = GoogleDriveFolder::query()->where($key)->first();
            if ($known) {
                $this->authorization->checkFolder($account, $known->drive_folder_id, $parent);

                return $known->drive_folder_id;
            }

            $id = $this->client->folder($account, $name, $parent);
            GoogleDriveFolder::create([...$key, 'drive_folder_id' => $id]);

            return $id;
        });
    }

    private function matches(AttendancePhoto $photo, string $bytes): bool
    {
        return strlen($bytes) === $photo->file_size && hash_equals($photo->sha256, hash('sha256', $bytes));
    }

    private function local(AttendancePhoto $photo): ?string
    {
        if (! $photo->isCapture() || $photo->local_deleted_at) {
            return null;
        }
        $bytes = Storage::disk('local')->get($photo->storage_path);

        return is_string($bytes) && $this->matches($photo, $bytes) ? $bytes : null;
    }

    /** @return array<string,mixed> */
    private function verifiedMetadata(AttendancePhoto $photo, GoogleDriveConnection $account): array
    {
        $id = $photo->drive_file_id ?? throw new DriveException('Missing file reference.');
        $file = $this->client->metadata($account, $id);
        if (($file['trashed'] ?? true) || ($file['id'] ?? null) !== $id) {
            throw new DriveException('Drive file missing or in trash.', 'missing');
        }
        if (($file['shared'] ?? true) || ! ($file['ownedByMe'] ?? false) || ! ($file['capabilities']['canDownload'] ?? false)
            || ! $photo->drive_folder_id || ! in_array($photo->drive_folder_id, $file['parents'] ?? [], true)) {
            throw new DriveException('Drive file permissions or location changed.', 'privacy');
        }
        $checksum = $file['sha256Checksum'] ?? null;
        if (($file['mimeType'] ?? null) !== 'image/jpeg' || (int) ($file['size'] ?? -1) !== $photo->file_size
            || ($checksum !== null && ! hash_equals($photo->sha256, $checksum))) {
            throw new DriveException('Drive verification failed. Local data retained.', 'mismatch');
        }

        return $file;
    }

    private function verifiedDownload(AttendancePhoto $photo, GoogleDriveConnection $account): string
    {
        $id = $photo->drive_file_id ?? throw new DriveException('Missing file reference.');
        $bytes = $this->client->download($account, $id);
        if (! $this->matches($photo, $bytes)) {
            throw new DriveException('Photo does not match the captured image.', 'mismatch');
        }

        return $bytes;
    }

    private function recover(AttendancePhoto $photo, GoogleDriveConnection $account): string
    {
        $this->verifiedMetadata($photo, $account);

        return $this->verifiedDownload($photo, $account);
    }

    public function read(AttendancePhoto $photo): string
    {
        if (! $photo->isCapture() || $photo->employee_id !== $photo->attendanceRecord->employee_id) {
            throw new DriveException('Photo unavailable.', 'missing');
        }
        $local = $this->local($photo);
        if ($local !== null) {
            return $local;
        }
        if (! $photo->isUploaded() || ! $photo->drive_file_id) {
            $photo->forceFill(['remote_status' => 'local_missing'])->save();
            throw new DriveException('No verified photo available.', 'missing');
        }
        $account = GoogleDriveConnection::findOrFail($photo->drive_connection_id);
        if (! $account->google_account_id || ! $account->tested_at) {
            throw new DriveException('Reconnect the archive to view this photo.');
        }

        try {
            $bytes = $this->recover($photo, $account);
            $photo->forceFill(['last_remote_check_at' => now(), 'remote_status' => 'available'])->save();

            return $bytes;
        } catch (DriveException $error) {
            $this->problem($photo, $account, $error);
            throw $error;
        }
    }

    public function verifyPilot(GoogleDriveConnection $connection): void
    {
        $photo = AttendancePhoto::query()->captures()->where('drive_connection_id', $connection->id)
            ->whereNotNull('verified_at')->latest('verified_at')->first();
        if (! $connection->ready() || ! $photo?->isUploaded()) {
            throw new DriveException('Test Drive and transfer a sample photo before activating automation.');
        }
        $this->recover($photo, $connection);
        AuditLog::record('drive.recovery_tested', $photo);
    }

    public function cleanup(AttendancePhoto $photo, GoogleDriveConnection $connection): bool
    {
        if (! config('services.google_drive.cleanup') || ! $connection->ready() || ! $connection->enabled_at
            || ! $photo->isCapture() || ! $photo->isUploaded() || $photo->drive_connection_id !== $connection->id
            || $photo->local_deleted_at || ! $photo->verified_at || $photo->verified_at->gt(now()->subDays(self::RECOVERY_DAYS))
            || $photo->drive_sha256_checksum !== $photo->sha256) {
            return false;
        }

        try {
            $this->recover($photo, $connection);
        } catch (DriveException $error) {
            $this->problem($photo, $connection, $error);

            return false;
        }

        if (! $connection->refresh()->ready() || ! $connection->enabled_at || ! Storage::disk('local')->delete($photo->storage_path)) {
            AuditLog::record('photo.cleanup_failed', $photo);

            return false;
        }
        $photo->forceFill(['local_deleted_at' => now(), 'remote_status' => 'available', 'last_remote_check_at' => now()])->save();
        AuditLog::record('photo.local_removed', $photo, workplaceId: $photo->attendanceRecord->workplace_id);

        return true;
    }

    private function problem(AttendancePhoto $photo, GoogleDriveConnection $account, DriveException $error): void
    {
        $this->authorization->pause($account, $error);
        $status = in_array($error->reason, ['missing', 'mismatch'], true) ? $error->reason : 'inaccessible';
        $photo->forceFill(['last_remote_check_at' => now(), 'remote_status' => $status])->save();
        AuditLog::record('photo.remote_check_failed', $photo, newValues: ['reason' => $error->reason]);
    }
}
