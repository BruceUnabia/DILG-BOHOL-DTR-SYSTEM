<?php

namespace App\Services\GoogleDrive;

use RuntimeException;

final class DriveException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason = 'inaccessible',
        public readonly bool $retryable = false,
    ) {
        parent::__construct($message);
    }
}
