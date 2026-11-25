<?php

namespace App\Enums;

enum PhotoUploadStatus: string
{
    case AwaitingUpload = 'awaiting_upload';
    case Uploading = 'uploading';
    case Uploaded = 'uploaded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingUpload => 'Awaiting Upload',
            self::Uploading => 'Uploading',
            self::Uploaded => 'Uploaded',
            self::Failed => 'Failed',
        };
    }
}
