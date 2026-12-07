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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, GoogleDriveConnector $drive): Response
    {
        $user = $request->user();
        $attendance = AttendanceRecord::query()->when($user->isOfficeAdmin(), fn (Builder $query) => $query->where('workplace_id', $user->workplace_id));
        $employees = Employee::query()->when($user->isOfficeAdmin(), fn (Builder $query) => $query->where('default_workplace_id', $user->workplace_id));
        $today = (clone $attendance)->notVoided()->whereDate('recorded_at', today());
        $reviewStatus = $user->isHumanResources() ? RequestStatus::Endorsed : RequestStatus::Pending;

        $photoCounts = AttendancePhoto::query()
            ->when(! $user->isHumanResources(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->selectRaw('upload_status, count(*) as total')
            ->groupBy('upload_status')
            ->pluck('total', 'upload_status');

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'totalEmployees' => (clone $employees)->where('is_active', true)->count(),
                'todayTimeIns' => (clone $today)->where('type', AttendanceType::TimeIn)->count(),
                'todayTimeOuts' => (clone $today)->where('type', AttendanceType::TimeOut)->count(),
                'currentlyClockedIn' => (clone $attendance)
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
                'pendingCorrections' => CorrectionRequest::query()->whereIn('employee_id', (clone $employees)->select('id'))->where('status', $reviewStatus)->count(),
                'pendingOutsideWork' => OutsideWorkRecord::query()->whereIn('employee_id', (clone $employees)->select('id'))->where('status', $reviewStatus)->count(),
            ],
            'recentRecords' => AttendanceRecordResource::collection(
                $attendance
                    ->with(['employee', 'workplace', 'photo'])
                    ->latest('recorded_at')
                    ->latest('id')
                    ->limit(10)
                    ->get(),
            ),
            'failedPhotos' => AttendancePhotoResource::collection(
                AttendancePhoto::query()
                    ->when(! $user->isHumanResources(), fn (Builder $query) => $query->whereRaw('1 = 0'))
                    ->where('upload_status', PhotoUploadStatus::Failed)
                    ->latest('id')
                    ->limit(5)
                    ->get(),
            ),
            'driveConnected' => $user->isHumanResources() && $drive->isConfigured() && $drive->isConnected(),
        ]);
    }
}
