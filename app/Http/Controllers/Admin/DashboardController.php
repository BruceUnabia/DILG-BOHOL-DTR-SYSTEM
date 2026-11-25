<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceType;
use App\Enums\GeofenceStatus;
use App\Enums\PhotoUploadStatus;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttendancePhotoResource;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use App\Services\GoogleDrive\GoogleDriveConnector;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(GoogleDriveConnector $drive): Response
    {
        $today = AttendanceRecord::query()->notVoided()->whereDate('recorded_at', today());

        $photoCounts = AttendancePhoto::query()
            ->selectRaw('upload_status, count(*) as total')
            ->groupBy('upload_status')
            ->pluck('total', 'upload_status');

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'totalEmployees' => Employee::query()->where('is_active', true)->count(),
                'todayTimeIns' => (clone $today)->where('type', AttendanceType::TimeIn)->count(),
                'todayTimeOuts' => (clone $today)->where('type', AttendanceType::TimeOut)->count(),
                'currentlyClockedIn' => AttendanceRecord::query()
                    ->notVoided()
                    ->where('type', AttendanceType::TimeIn)
                    ->whereDoesntHave('timeOut', fn ($query) => $query->whereNull('voided_at'))
                    ->distinct()
                    ->count('employee_id'),
                'outsideToday' => (clone $today)->where('geofence_status', GeofenceStatus::Outside)->count(),
                'unverifiedToday' => (clone $today)->where('geofence_status', GeofenceStatus::Unverified)->count(),
                'pendingUploads' => (int) ($photoCounts[PhotoUploadStatus::AwaitingUpload->value] ?? 0)
                    + (int) ($photoCounts[PhotoUploadStatus::Uploading->value] ?? 0),
                'uploadedPhotos' => (int) ($photoCounts[PhotoUploadStatus::Uploaded->value] ?? 0),
                'failedUploads' => (int) ($photoCounts[PhotoUploadStatus::Failed->value] ?? 0),
                'pendingCorrections' => CorrectionRequest::query()->where('status', RequestStatus::Pending)->count(),
                'pendingOutsideWork' => OutsideWorkRecord::query()->where('status', RequestStatus::Pending)->count(),
            ],
            'recentRecords' => AttendanceRecordResource::collection(
                AttendanceRecord::query()
                    ->with(['employee', 'workplace', 'photo'])
                    ->latest('recorded_at')
                    ->latest('id')
                    ->limit(10)
                    ->get(),
            ),
            'failedPhotos' => AttendancePhotoResource::collection(
                AttendancePhoto::query()
                    ->where('upload_status', PhotoUploadStatus::Failed)
                    ->latest('id')
                    ->limit(5)
                    ->get(),
            ),
            'driveConnected' => $drive->isConfigured() && $drive->isConnected(),
        ]);
    }
}
