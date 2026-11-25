<?php

namespace App\Services\GoogleDrive;

use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Psr\Http\Message\ResponseInterface;

/**
 * Real Google Drive API calls through the official google/apiclient library.
 *
 * Files and folders are created without any permission changes, so they stay private to the
 * connected account. supportsAllDrives is set so a Shared Drive folder ID also works as the root.
 */
class GoogleDriveApi implements DriveApi
{
    private const FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    private ?Drive $service = null;

    public function __construct(private GoogleDriveConnector $connector) {}

    public function findFolder(string $name, string $parentId): ?string
    {
        $query = sprintf(
            "mimeType = '%s' and name = '%s' and '%s' in parents and trashed = false",
            self::FOLDER_MIME_TYPE,
            $this->escapeQueryValue($name),
            $this->escapeQueryValue($parentId),
        );

        $result = $this->drive()->files->listFiles([
            'q' => $query,
            'fields' => 'files(id, name)',
            'pageSize' => 10,
            'orderBy' => 'createdTime',
            'supportsAllDrives' => true,
            'includeItemsFromAllDrives' => true,
        ]);

        $files = $result->getFiles();

        return $files === [] ? null : $files[0]->getId();
    }

    public function createFolder(string $name, string $parentId): string
    {
        $folder = $this->drive()->files->create(new DriveFile([
            'name' => $name,
            'mimeType' => self::FOLDER_MIME_TYPE,
            'parents' => [$parentId],
        ]), [
            'fields' => 'id',
            'supportsAllDrives' => true,
        ]);

        return (string) $folder->getId();
    }

    public function uploadFile(string $contents, string $name, string $mimeType, string $parentId): DriveUploadedFile
    {
        $file = $this->drive()->files->create(new DriveFile([
            'name' => $name,
            'parents' => [$parentId],
        ]), [
            'data' => $contents,
            'mimeType' => $mimeType,
            'uploadType' => 'multipart',
            'fields' => 'id, name, parents, md5Checksum, size, webViewLink',
            'supportsAllDrives' => true,
        ]);

        return new DriveUploadedFile(
            id: (string) $file->getId(),
            name: (string) $file->getName(),
            parents: array_values((array) $file->getParents()),
            md5Checksum: $file->getMd5Checksum(),
            size: $file->getSize() === null ? null : (int) $file->getSize(),
            webViewLink: $file->getWebViewLink(),
        );
    }

    public function downloadFile(string $fileId): string
    {
        /** @var ResponseInterface $response */
        $response = $this->drive()->files->get($fileId, ['alt' => 'media', 'supportsAllDrives' => true]);

        return (string) $response->getBody();
    }

    public function accountEmail(): ?string
    {
        return $this->drive()->about->get(['fields' => 'user(emailAddress)'])->getUser()?->getEmailAddress();
    }

    private function drive(): Drive
    {
        return $this->service ??= new Drive($this->connector->authorizedClient());
    }

    private function escapeQueryValue(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }
}
