<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceSource;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\PhotoUploadStatus;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AccessCodeRequest;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\GoogleDriveConnection;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final class ActivityNotifications
{
    /** @var array<string,array{title:string,href:string,count:int,version:?string}> */
    private array $items = [];

    /**
     * @param  array<string,string>  $versions
     * @return array<string,array{title:string,href:string,count:int,version:?string}>
     */
    public static function forUser(User $user, array $versions = []): array
    {
        $notifications = new self;
        if ($versions === []) {
            return $notifications->feed($user);
        }

        return DB::transaction(function () use ($notifications, $user, $versions) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            return $notifications->feed($user, $versions);
        });
    }

    /**
     * @param  array<string,string>  $versions
     * @return array<string,array{title:string,href:string,count:int,version:?string}>
     */
    private function feed(User $user, array $versions = []): array
    {
        $this->collect($user);
        $reads = DB::table('notification_reads')->where('user_id', $user->id);
        $seen = json_decode($reads->value('seen') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $retained = [];

        foreach ($this->items as $key => $item) {
            if ($item['version'] === null) {
                continue;
            }

            // A delayed click can only acknowledge records present in the displayed snapshot.
            $current = explode(',', $item['version']);
            $acknowledged = array_merge($seen[$key] ?? [], explode(',', $versions[$key] ?? ''));
            $retained[$key] = array_values(array_intersect($current, $acknowledged));
            $unread = array_diff($current, $retained[$key]);
            $this->items[$key]['count'] = count($unread);
            $this->items[$key]['version'] = implode(',', $unread);
        }

        if ($versions !== []) {
            $reads->updateOrInsert(['user_id' => $user->id], ['seen' => json_encode($retained, JSON_THROW_ON_ERROR)]);
        }

        return $this->items;
    }

    private function collect(User $user): void
    {
        if ($user->can('employee')) {
            $this->personal($user->employee);
        }
        if ($user->can('admin')) {
            if ($user->can('review-access-codes')) {
                $pending = AccessCodeRequest::query()->forReviewer($user)->where('status', RequestStatus::Pending);
                $this->add('codes', 'Access codes awaiting approval', 'admin.access-codes.index', $pending->count());
            }
            if ($user->can('review-attendance-requests') || $user->role === UserRole::ProvincialDirector) {
                $this->reviews($user);
            }
            if ($user->can('monitor-attendance')) {
                $this->monitoring($user);
            }
            if ($user->can('hr')) {
                $failed = AttendancePhoto::query()->captures()->where('upload_status', PhotoUploadStatus::Failed)->count();
                $this->add('drive', 'Failed photo transfers', 'admin.attendance.index', $failed, ['photo_status' => 'failed']);
                if (GoogleDriveConnection::department()?->last_error) {
                    $this->add('connection', 'Check the Google Drive connection', 'admin.google-drive.index', 1);
                }
            }
        }
    }

    private function reviews(User $user): void
    {
        $corrections = CorrectionRequest::query()->when($user->isWorkplaceReviewer(), fn (Builder $query) => $query
            ->where(fn (Builder $requests) => $requests->whereNull('attendance_record_id')
                ->orWhereRelation('attendanceRecord', 'workplace_id', $user->workplace_id)));

        if ($user->role === UserRole::ProvincialDirector) {
            $this->monitor('corrections-pending', 'Corrections · pending', 'admin.corrections.index',
                $corrections->where('status', RequestStatus::Pending)->toBase(), ['status' => 'pending']);
            $this->monitor('business-awaiting', 'Official Business · awaiting review', 'admin.outside-work.index',
                OutsideWorkRecord::query()->whereIn('status', OutsideWorkRecord::AWAITING)->toBase(), ['status' => 'awaiting']);

            return;
        }

        $this->add('business-awaiting', 'Official Business · awaiting your review', 'admin.outside-work.index',
            OutsideWorkRecord::query()->awaitingReviewBy($user)->count(), ['status' => 'awaiting', 'review' => 1]);

        $this->add('corrections-review', 'Corrections · awaiting your review', 'admin.corrections.index',
            $corrections->awaitingReviewBy($user)->count(), ['review' => 1]);
    }

    private function personal(Employee $employee): void
    {
        $open = $employee->openTimeIn();
        if ($open && $open->effective_at->lt(today()) && ! $open->awaitingMissingTimeOut()) {
            $this->add('missing', 'Submit a missing time-out', 'corrections.index', 1, ['record' => $open->id, 'type' => 'missing_time_out']);
        }

        $ticket = AccessCodeRequest::latestFor($employee);
        $status = $ticket?->displayStatus();
        if ($status === 'approved' && $employee->defaultWorkplace?->is_active && ! $employee->completedFieldOfficerDay()) {
            $this->add('code-ready', 'Your attendance code is ready', 'dashboard', 1);
        }

        $since = now()->subWeek();
        $tickets = AccessCodeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('user_id', $employee->user_id)
            ->where('workplace_id', $employee->default_workplace_id)
            ->whereIn('status', [RequestStatus::Rejected, RequestStatus::Approved])
            ->where(fn (Builder $query) => $query->where('updated_at', '>=', $since)
                ->orWhereRelation('accessCode', 'expires_at', '>=', $since)
                ->orWhereRelation('accessCode', 'revoked_at', '>=', $since))
            ->with('accessCode')->latest('id')->get()
            ->filter(fn (AccessCodeRequest $request) => match ($request->displayStatus()) {
                'revoked' => ($request->accessCode?->revoked_at ?? $request->updated_at)?->gte($since),
                'expired' => $request->accessCode?->expires_at?->gte($since),
                'rejected' => ($request->reviewed_at ?? $request->updated_at)?->gte($since),
                default => false,
            });
        if ($tickets->isNotEmpty()) {
            $outcomes = $tickets->map(fn (AccessCodeRequest $request) => $request->displayStatus())->unique();
            $title = $outcomes->count() === 1 ? 'Attendance code · '.$outcomes->first() : 'Attendance code updates';
            $this->add('code-update', $title, 'dashboard', $tickets->count(), [], $tickets->map(fn (AccessCodeRequest $request) => $request->id.'-'.$request->displayStatus())->implode(','));
        }

        foreach (['corrections' => $employee->correctionRequests(), 'business' => $employee->outsideWorkRecords()] as $key => $query) {
            $route = $key === 'business' ? 'outside-work.index' : 'corrections.index';
            $title = $key === 'business' ? 'Official Business' : 'Corrections';
            $updates = $query->whereIn('status', [RequestStatus::Approved, RequestStatus::Rejected])
                ->where('reviewed_at', '>=', now()->subWeek())->toBase()->get(['id', 'status', 'reviewed_at'])->groupBy('status');
            foreach ($updates as $status => $records) {
                $version = $records->map(fn ($record) => $record->id.'@'.$record->reviewed_at)->implode(',');
                $this->add($key.'-'.$status, $title.' · '.$status, $route, $records->count(),
                    $records->count() === 1 ? ['request_id' => $records->first()->id] : ['status' => $status, 'recent' => 1], $version);
            }
        }
    }

    private function monitoring(User $user): void
    {
        $date = today()->toDateString();
        $dates = ['date_from' => $date, 'date_to' => $date];
        $scans = AttendanceRecord::query()->notVoided()->where('source', AttendanceSource::Scan);
        $outside = (clone $scans)->where('geofence_status', GeofenceStatus::Outside)
            ->whereNotNull('latitude')->where('recorded_at', '>=', today())->where('recorded_at', '<', today()->addDay());
        $this->monitor('outside', 'Outside the geofence today', 'admin.map', $outside->toBase(),
            [...$dates, 'geofence_status' => 'outside']);

        $gps = $scans->where('geofence_status', GeofenceStatus::Unverified)
            ->where('effective_at', '>=', today())->where('effective_at', '<', today()->addDay());
        if ($user->isHumanResources()) {
            $this->monitor('gps', 'Unverified locations today', 'admin.employee-monitoring.index',
                $gps->where('location_source', '!=', LocationSource::Simulated)->toBase(),
                [...$dates, 'sort' => 'unverified', 'direction' => 'desc']);
        } else {
            $this->monitor('gps', 'Unverified locations today', 'admin.attendance.index',
                $gps->toBase(), [...$dates, 'exception' => 'unverified']);
        }

        $missing = AttendanceRecord::query()->notVoided()->withoutTimeOut()->where('effective_at', '<', today());
        $this->monitor('timeouts', 'Missing time-outs', 'admin.attendance.index', $missing->toBase(),
            ['exception' => 'missing_time_out']);

        $filters = ['date_from' => today()->startOfMonth()->toDateString(), 'date_to' => $date, 'outcome' => 'no_punch'];
        $this->monitor('unmatched', 'Codes used without attendance this month', 'admin.access-code-monitoring.index',
            app(AccessCodeMonitoring::class)->requests($filters), $filters);
    }

    /** @param array<string,int|string> $filters */
    private function monitor(string $key, string $title, string $route, QueryBuilder $query, array $filters): void
    {
        $ids = $query->pluck('id');
        $this->add($key, $title, $route, $ids->count(), $filters, $ids->implode(','));
    }

    /** @param array<string,int|string> $filters */
    private function add(string $key, string $title, string $route, int $count, array $filters = [], ?string $version = null): void
    {
        if ($count > 0) {
            $href = route($route, $filters, false);
            $this->items[$key] = compact('title', 'href', 'count', 'version');
        }
    }
}
