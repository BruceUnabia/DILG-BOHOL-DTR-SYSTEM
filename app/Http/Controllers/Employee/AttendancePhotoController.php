<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreAttendancePhotoRequest;
use App\Http\Resources\AttendancePhotoResource;
use App\Models\AttendanceRecord;
use App\Services\Photos\VerificationPhotoProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Exceptions\DecoderException;

class AttendancePhotoController extends Controller
{
    /**
     * Receive the selfie taken after a time-out, watermark it and store it privately.
     * The weekly photos:transfer-to-drive command moves it to Google Drive.
     */
    public function store(StoreAttendancePhotoRequest $request, AttendanceRecord $attendanceRecord, VerificationPhotoProcessor $processor): JsonResponse
    {
        /** @var UploadedFile $upload */
        $upload = $request->file('photo');

        try {
            $photo = $processor->process($upload, $attendanceRecord);
        } catch (DecoderException) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be read as an image.']);
        }

        return AttendancePhotoResource::make($photo->refresh())
            ->response()
            ->setStatusCode(201);
    }
}
