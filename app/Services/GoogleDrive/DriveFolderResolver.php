<?php

namespace App\Services\GoogleDrive;

use App\Models\AttendanceRecord;
use App\Models\GoogleDriveFolder;
use Illuminate\Support\Facades\Cache;

/**
 * Builds DTR_Verification_Photos/YEAR/MONTH/EMPLOYEE_ID in Google Drive, creating only the
 * folders that are missing.
 *
 * Known folder IDs are kept in google_drive_folders so Drive is not searched on every upload,
 * and a cache lock makes sure two uploads running at once cannot create the same folder twice.
 */
class DriveFolderResolver
{
    public function __construct(
        private DriveApi $drive,
        private GoogleDriveConnector $connector,
    ) {}

    /**
     * @return array{id: string, path: string}
     */
    public function folderFor(AttendanceRecord $record): array
    {
        $record->loadMissing('employee');
        $rootName = (string) config('services.google_drive.root_folder_name');

        $segments = [
            $record->recorded_at->format('Y'),
            $record->recorded_at->format('F'),
            $record->employee->employee_code,
        ];

        $folderId = $this->rootFolderId();

        foreach ($segments as $segment) {
            $folderId = $this->findOrCreate($segment, $folderId);
        }

        return [
            'id' => $folderId,
            'path' => $rootName.'/'.implode('/', $segments),
        ];
    }

    /**
     * The configured root folder, or one this app created (and remembered) in My Drive.
     */
    public function rootFolderId(): string
    {
        $configured = config('services.google_drive.root_folder_id');

        if (filled($configured)) {
            return (string) $configured;
        }

        $connection = $this->connector->connection();

        if ($connection?->root_folder_id) {
            return $connection->root_folder_id;
        }

        $rootId = $this->findOrCreate((string) config('services.google_drive.root_folder_name'), 'root');
        $connection?->update(['root_folder_id' => $rootId]);

        return $rootId;
    }

    public function findOrCreate(string $name, string $parentId): string
    {
        $known = $this->known($name, $parentId);

        if ($known !== null) {
            return $known;
        }

        return Cache::lock('drive-folder:'.sha1($parentId.'/'.$name), 30)->block(20, function () use ($name, $parentId) {
            $known = $this->known($name, $parentId);

            if ($known !== null) {
                return $known;
            }

            $folderId = $this->drive->findFolder($name, $parentId) ?? $this->drive->createFolder($name, $parentId);

            GoogleDriveFolder::create([
                'parent_drive_id' => $parentId,
                'name' => $name,
                'drive_folder_id' => $folderId,
            ]);

            return $folderId;
        });
    }

    private function known(string $name, string $parentId): ?string
    {
        return GoogleDriveFolder::query()
            ->where('parent_drive_id', $parentId)
            ->where('name', $name)
            ->value('drive_folder_id');
    }
}
