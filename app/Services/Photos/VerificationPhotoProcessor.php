<?php

namespace App\Services\Photos;

use App\Enums\LocationSource;
use App\Enums\PhotoReviewStatus;
use App\Enums\PhotoUploadStatus;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\Geometry\Factories\RectangleFactory;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Typography\FontFactory;

/**
 * Turns an uploaded selfie into the official verification photo:
 * re-encodes it (dropping EXIF and anything else embedded in the file), stamps a
 * server-generated watermark into the pixels, and stores it on the private disk.
 */
class VerificationPhotoProcessor
{
    /**
     * @throws DecoderException when the upload is not a decodable image
     */
    public function process(UploadedFile $upload, AttendanceRecord $record): AttendancePhoto
    {
        $receivedAt = now();
        $record->loadMissing(['employee', 'workplace']);

        $sourcePath = (string) $upload->getRealPath();
        $originalSha256 = (string) hash_file('sha256', $sourcePath);

        $image = ImageManager::usingDriver(GdDriver::class)->decodePath($sourcePath);
        $maxDimension = config()->integer('dtr.photos.output_max_dimension');
        $image->scaleDown($maxDimension, $maxDimension);

        $this->applyWatermark($image, $this->watermarkLines($record, $receivedAt));

        $jpeg = (string) $image->encode(new JpegEncoder(
            quality: config()->integer('dtr.photos.output_jpeg_quality'),
            strip: true,
        ));

        $processedFilename = sprintf('%s_%s.jpg', $record->transaction_number, $record->type->label());
        $storagePath = sprintf(
            '%s/%s/%s_%s.jpg',
            config('dtr.photos.directory'),
            $record->recorded_at->format('Y/m'),
            Str::beforeLast($processedFilename, '.jpg'),
            Str::lower(Str::random(8)),
        );

        Storage::disk(config('dtr.photos.disk'))->put($storagePath, $jpeg);

        return AttendancePhoto::create([
            'attendance_record_id' => $record->id,
            'employee_id' => $record->employee_id,
            'original_filename' => Str::limit($upload->getClientOriginalName() ?: 'camera-capture.jpg', 250, ''),
            'processed_filename' => $processedFilename,
            'storage_path' => $storagePath,
            'mime_type' => 'image/jpeg',
            'file_size' => strlen($jpeg),
            'width' => $image->width(),
            'height' => $image->height(),
            'sha256' => hash('sha256', $jpeg),
            'original_sha256' => $originalSha256,
            'received_at' => $receivedAt,
            'upload_status' => PhotoUploadStatus::AwaitingUpload,
            'review_status' => PhotoReviewStatus::PendingReview,
        ]);
    }

    /**
     * The text stamped on every verification photo. All values come from the server.
     *
     * @return list<string>
     */
    public function watermarkLines(AttendanceRecord $record, CarbonInterface $receivedAt): array
    {
        $format = 'Y-m-d h:i:s A';
        $timezone = $record->recorded_at->format('T');

        $lines = [
            'DTR VERIFICATION',
            'Employee: '.$record->employee->employee_code.' - '.$record->employee->full_name,
            'Transaction: '.$record->transaction_number,
            'Transaction Type: '.$record->type->label(),
            'Attendance Time: '.$record->recorded_at->format($format).' '.$timezone,
            'Photo Received: '.$receivedAt->format($format).' '.$timezone,
            'Workplace: '.$record->workplace->name,
            'Geofence: '.$record->geofence_status->label()
                .($record->distance_meters !== null ? sprintf(' (%s m from site)', number_format($record->distance_meters)) : ''),
        ];

        if ($record->location_source === LocationSource::Simulated) {
            $lines[] = 'LOCATION: SIMULATED - NOT GPS EVIDENCE';
        }

        return $lines;
    }

    /**
     * Draw a dark panel across the bottom of the image and write the lines on it.
     *
     * @param  list<string>  $lines
     */
    private function applyWatermark(ImageInterface $image, array $lines): void
    {
        $fontSize = max(12, (int) round($image->width() / 42));
        $lineHeight = (int) round($fontSize * 1.45);
        $padding = (int) round($fontSize * 0.9);
        $panelHeight = $padding * 2 + $lineHeight * count($lines);
        $panelTop = $image->height() - $panelHeight;

        $image->drawRectangle(function (RectangleFactory $rectangle) use ($image, $panelHeight, $panelTop) {
            $rectangle->at(0, $panelTop);
            $rectangle->size($image->width(), $panelHeight);
            $rectangle->background('rgba(0, 0, 0, 0.68)');
        });

        foreach ($lines as $index => $line) {
            $isHeading = $index === 0;

            $image->text($line, $padding, $panelTop + $padding + $index * $lineHeight, function (FontFactory $font) use ($fontSize, $isHeading) {
                $font->filepath(resource_path('fonts/'.($isHeading ? 'IBMPlexMono-Bold.ttf' : 'IBMPlexMono-Regular.ttf')));
                $font->size($isHeading ? $fontSize * 1.15 : $fontSize);
                $font->color($isHeading ? '#facc15' : '#ffffff');
                $font->align('left', 'top');
            });
        }
    }
}
