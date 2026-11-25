<?php

namespace App\Services\GoogleDrive;

/**
 * The small part of the Google Drive API this application uses.
 *
 * The production binding is GoogleDriveApi, which calls the real API. Automated tests bind an
 * in-memory fake; those tests prove the application logic, never that a real upload happened.
 */
interface DriveApi
{
    /**
     * Find a non-trashed folder with this exact name directly inside the parent.
     */
    public function findFolder(string $name, string $parentId): ?string;

    /**
     * Create a private folder inside the parent and return its Drive ID.
     */
    public function createFolder(string $name, string $parentId): string;

    /**
     * Upload file contents into the folder and return Drive's response metadata.
     */
    public function uploadFile(string $contents, string $name, string $mimeType, string $parentId): DriveUploadedFile;

    /**
     * Download a file's contents.
     */
    public function downloadFile(string $fileId): string;

    /**
     * The email address of the connected Google account.
     */
    public function accountEmail(): ?string;
}
