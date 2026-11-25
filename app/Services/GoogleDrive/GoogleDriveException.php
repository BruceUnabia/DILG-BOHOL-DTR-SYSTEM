<?php

namespace App\Services\GoogleDrive;

use RuntimeException;

class GoogleDriveException extends RuntimeException
{
    /**
     * Whether retrying the same operation later could succeed without an administrator acting first.
     */
    public bool $retryable = true;

    public static function notConfigured(): self
    {
        $exception = new self('Google Drive is not configured. Set GOOGLE_DRIVE_CLIENT_ID and GOOGLE_DRIVE_CLIENT_SECRET (see GOOGLE_DRIVE_SETUP.md).');
        $exception->retryable = false;

        return $exception;
    }

    public static function notConnected(): self
    {
        $exception = new self('No Google account is connected. An administrator must open Admin > Google Drive and click "Connect Google Drive".');
        $exception->retryable = false;

        return $exception;
    }

    public static function authorizationFailed(string $reason): self
    {
        $exception = new self('Google rejected the stored authorization ('.$reason.'). Reconnect Google Drive from Admin > Google Drive.');
        $exception->retryable = false;

        return $exception;
    }

    public static function verificationFailed(string $reason): self
    {
        return new self('Upload could not be verified against the Drive API response: '.$reason);
    }
}
