<?php

namespace Tests\Fakes;

use App\Services\GoogleDrive\DriveApi;
use App\Services\GoogleDrive\DriveUploadedFile;
use RuntimeException;

/**
 * In-memory stand-in for Google Drive used by automated tests.
 *
 * Tests using this fake verify the application's folder organisation, verification and retry
 * logic. They do NOT prove that a real upload works; see tests/Integration for that.
 */
class FakeDriveApi implements DriveApi
{
    /** @var array<string, array{name: string, parent: string}> */
    public array $folders = [];

    /** @var array<string, array{name: string, parent: string, contents: string, mime: string}> */
    public array $files = [];

    public int $createFolderCalls = 0;

    public ?string $failUploadsWith = null;

    public ?string $corruptChecksum = null;

    private int $sequence = 0;

    public function findFolder(string $name, string $parentId): ?string
    {
        foreach ($this->folders as $id => $folder) {
            if ($folder['name'] === $name && $folder['parent'] === $parentId) {
                return $id;
            }
        }

        return null;
    }

    public function createFolder(string $name, string $parentId): string
    {
        $this->createFolderCalls++;
        $id = 'folder-'.(++$this->sequence);
        $this->folders[$id] = ['name' => $name, 'parent' => $parentId];

        return $id;
    }

    public function uploadFile(string $contents, string $name, string $mimeType, string $parentId): DriveUploadedFile
    {
        if ($this->failUploadsWith !== null) {
            throw new RuntimeException($this->failUploadsWith);
        }

        $id = 'file-'.(++$this->sequence);
        $this->files[$id] = ['name' => $name, 'parent' => $parentId, 'contents' => $contents, 'mime' => $mimeType];

        return new DriveUploadedFile(
            id: $id,
            name: $name,
            parents: [$parentId],
            md5Checksum: $this->corruptChecksum ?? md5($contents),
            size: strlen($contents),
            webViewLink: 'https://drive.google.com/file/d/'.$id.'/view',
        );
    }

    public function downloadFile(string $fileId): string
    {
        return $this->files[$fileId]['contents'] ?? throw new RuntimeException('File not found: '.$fileId);
    }

    public function accountEmail(): ?string
    {
        return 'fake-drive@example.com';
    }

    /**
     * The folder names from the root down to the given folder, e.g. "DTR_Verification_Photos/2026/November/EMP-001".
     */
    public function pathOf(string $folderId): string
    {
        $segments = [];

        while (isset($this->folders[$folderId])) {
            array_unshift($segments, $this->folders[$folderId]['name']);
            $folderId = $this->folders[$folderId]['parent'];
        }

        return implode('/', $segments);
    }
}
