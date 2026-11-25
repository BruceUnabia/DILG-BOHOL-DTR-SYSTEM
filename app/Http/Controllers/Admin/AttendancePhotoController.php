<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PhotoReviewStatus;
use App\Enums\PhotoUploadStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttendancePhotoResource;
use App\Jobs\UploadAttendancePhotoToDrive;
use App\Models\AttendancePhoto;
use App\Models\AuditLog;
use App\Services\GoogleDrive\DriveApi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class AttendancePhotoController extends Controller
{
    /**
     * Google Drive upload history.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'upload_status' => ['nullable', Rule::enum(PhotoUploadStatus::class)],
            'review_status' => ['nullable', Rule::enum(PhotoReviewStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $photos = AttendancePhoto::query()
            ->with(['employee:id,employee_code,full_name', 'attendanceRecord:id,transaction_number,type,recorded_at,geofence_status,location_source'])
            ->when($filters['upload_status'] ?? null, fn (Builder $query, string $status) => $query->where('upload_status', $status))
            ->when($filters['review_status'] ?? null, fn (Builder $query, string $status) => $query->where('review_status', $status))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search) {
                $query->where('processed_filename', 'like', "%{$search}%")
                    ->orWhere('drive_file_id', 'like', "%{$search}%")
                    ->orWhereHas('employee', fn (Builder $employee) => $employee
                        ->where('employee_code', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%"));
            }))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AttendancePhoto $photo) => [
                ...AttendancePhotoResource::make($photo)->resolve($request),
                'employee' => $photo->employee->employee_code.' - '.$photo->employee->full_name,
                'transaction_number' => $photo->attendanceRecord->transaction_number,
                'attendance_time' => $photo->attendanceRecord->recorded_at->toIso8601String(),
                'geofence_status' => $photo->attendanceRecord->geofence_status->value,
                'drive_web_view_link' => $photo->drive_web_view_link,
            ]);

        return Inertia::render('admin/photos/Index', [
            'photos' => $photos,
            'filters' => $filters,
        ]);
    }

    /**
     * Stream the photo to an authorised administrator.
     *
     * source=drive (default once uploaded) downloads the file from Google Drive through the API,
     * proving the stored Drive file ID points at the real file. source=local serves the private copy.
     */
    public function image(Request $request, AttendancePhoto $photo, DriveApi $drive): HttpResponse
    {
        $source = $request->query('source', $photo->isUploaded() ? 'drive' : 'local');

        if ($source === 'drive') {
            abort_unless($photo->isUploaded(), 404, 'This photo has not been uploaded to Google Drive yet.');

            try {
                $contents = $drive->downloadFile((string) $photo->drive_file_id);
            } catch (Throwable $exception) {
                Log::warning('Could not download verification photo from Google Drive.', [
                    'photo_id' => $photo->id,
                    'error' => $exception->getMessage(),
                ]);

                abort(502, 'Google Drive download failed: '.$exception->getMessage());
            }
        } else {
            $disk = Storage::disk(config('dtr.photos.disk'));
            abort_unless($disk->exists($photo->storage_path), 404);
            $contents = (string) $disk->get($photo->storage_path);
        }

        return response($contents, 200, [
            'Content-Type' => $photo->mime_type,
            'Content-Disposition' => 'inline; filename="'.$photo->processed_filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Photo-Source' => $source === 'drive' ? 'google-drive' : 'local',
        ]);
    }

    /**
     * Queue another upload attempt for a photo that is not on Drive yet.
     */
    public function retry(AttendancePhoto $photo): RedirectResponse
    {
        if ($photo->isUploaded()) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('This photo is already on Google Drive.')]);

            return back();
        }

        $photo->forceFill([
            'upload_status' => PhotoUploadStatus::AwaitingUpload,
            'last_upload_error' => null,
        ])->save();

        UploadAttendancePhotoToDrive::dispatch($photo);

        AuditLog::record('photo.upload_retried', $photo);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Upload queued again.')]);

        return back();
    }

    public function review(Request $request, AttendancePhoto $photo): RedirectResponse
    {
        $validated = $request->validate([
            'review_status' => ['required', Rule::in([PhotoReviewStatus::Verified->value, PhotoReviewStatus::Flagged->value])],
            'review_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $before = $photo->review_status->value;

        $photo->forceFill([
            'review_status' => $validated['review_status'],
            'review_notes' => $validated['review_notes'] ?? null,
            'reviewed_by' => $request->user()?->id,
            'reviewed_at' => now(),
        ])->save();

        AuditLog::record('photo.reviewed', $photo, ['review_status' => $before], $validated);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo review saved.')]);

        return back();
    }
}
