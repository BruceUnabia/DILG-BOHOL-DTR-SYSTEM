<?php

namespace App\Services\GoogleDrive;

/**
 * The metadata Google Drive returned for a file it accepted.
 */
final readonly class DriveUploadedFile
{
    /**
     * @param  list<string>  $parents
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $parents,
        public ?string $md5Checksum,
        public ?int $size,
        public ?string $webViewLink,
    ) {}
}
