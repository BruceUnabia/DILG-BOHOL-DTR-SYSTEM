<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AttendancePhotoStorage
{
    public const DIRECTORY = 'attendance-captures/';

    public function store(UploadedFile $upload, AttendanceRecord $record, string $employeeName, string $path): void
    {
        $original = $upload->get();
        $image = is_string($original) ? @imagecreatefromstring($original) : false;
        if ($image === false) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be read. Take another photo.']);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 1600 / max($width, $height));
        $width = max(1, (int) round($width * $scale));
        $height = max(1, (int) round($height * $scale));
        $font = resource_path('fonts/IBMPlexMono-Regular.ttf');
        $fontSize = max(12, (int) round($width / 50));
        $lineHeight = (int) ceil($fontSize * 1.8);
        $padding = (int) ceil($fontSize * 0.8);
        $distance = $record->distance_meters;
        $name = trim(preg_replace('/\s+/u', ' ', $employeeName) ?? $employeeName);
        $charactersPerLine = max(1, (int) floor(($width - 2 * $padding) / $fontSize));
        $lines = [
            ...mb_str_split($name, $charactersPerLine),
            $record->recorded_at->format('Y-m-d'),
            $distance === null ? 'Distance unavailable' : 'Distance: '.number_format($distance, 0).' m',
        ];
        $outputHeight = max($height, $height + 2 * $padding + count($lines) * $lineHeight);
        $canvas = imagecreatetruecolor($width, $outputHeight);
        if ($canvas === false) {
            throw new RuntimeException('Could not allocate the attendance photo canvas.');
        }

        imagefill($canvas, 0, 0, 0x161616);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        foreach ($lines as $index => $line) {
            $baseline = $height + ($index + 1) * $lineHeight;
            if (imagettftext($canvas, $fontSize, 0, $padding, $baseline, 0xFFFFFF, $font, $line) === false) {
                throw new RuntimeException('Could not watermark the attendance photo.');
            }
        }

        ob_start();
        try {
            $jpeg = imagejpeg($canvas, quality: 86) ? ob_get_contents() : false;
        } finally {
            ob_end_clean();
        }
        if (! is_string($jpeg) || $jpeg === '') {
            throw new RuntimeException('Could not encode the attendance photo.');
        }

        $record->photo()->create([
            'employee_id' => $record->employee_id,
            'original_filename' => Str::limit($upload->getClientOriginalName(), 250, ''),
            'processed_filename' => $record->transaction_number.'.jpg',
            'storage_path' => $path,
            'mime_type' => 'image/jpeg',
            'file_size' => strlen($jpeg),
            'width' => $width,
            'height' => $outputHeight,
            'sha256' => hash('sha256', $jpeg),
            'original_sha256' => hash('sha256', (string) $original),
            'received_at' => $record->recorded_at,
        ]);

        if (! Storage::disk('local')->put($path, $jpeg)) {
            throw new RuntimeException('Could not store the attendance photo.');
        }
    }
}
