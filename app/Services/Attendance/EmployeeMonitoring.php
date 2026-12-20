<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceSource;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\RequestStatus;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class EmployeeMonitoring
{
    public const METRICS = ['issued', 'used', 'outside', 'outside_days', 'corrections', 'unverified'];

    /** @return Builder<Employee> */
    public function totals(CarbonImmutable $start, CarbonImmutable $endExclusive, ?int $employeeId = null): Builder
    {
        $codes = $this->issued($start, $endExclusive)
            ->when($employeeId, fn (Builder $query) => $query->where('access_code_requests.employee_id', $employeeId))
            ->select('access_code_requests.employee_id')
            ->selectRaw('COUNT(*) as issued, COUNT(CASE WHEN access_codes.use_count > 0 THEN 1 END) as used')
            ->groupBy('access_code_requests.employee_id');

        $locations = $this->locations($start, $endExclusive)
            ->when($employeeId, fn (Builder $query) => $query->where('employee_id', $employeeId))
            ->select('employee_id')
            ->selectRaw("COUNT(CASE WHEN geofence_status = 'outside' THEN 1 END) as outside_count,
                COUNT(DISTINCT CASE WHEN geofence_status = 'outside' THEN DATE(effective_at) END) as outside_days,
                COUNT(CASE WHEN geofence_status = 'unverified' THEN 1 END) as unverified")
            ->groupBy('employee_id');

        $corrections = $this->completed($start, $endExclusive)
            ->when($employeeId, fn (Builder $query) => $query->where('correction_requests.employee_id', $employeeId))
            ->select('correction_requests.employee_id')->selectRaw('COUNT(*) as corrections')
            ->groupBy('correction_requests.employee_id');

        return Employee::query()
            ->when($employeeId, fn (Builder $query) => $query->whereKey($employeeId))
            ->leftJoinSub($codes, 'codes', 'employees.id', '=', 'codes.employee_id')
            ->leftJoinSub($locations, 'locations', 'employees.id', '=', 'locations.employee_id')
            ->leftJoinSub($corrections, 'completed', 'employees.id', '=', 'completed.employee_id')
            ->select(['employees.id', 'employees.employee_code', 'employees.full_name', 'employees.default_workplace_id', 'employees.is_active'])
            ->selectRaw('COALESCE(codes.issued,0) as issued, COALESCE(codes.used,0) as used,
                COALESCE(locations.outside_count,0) as outside, COALESCE(locations.outside_days,0) as outside_days,
                COALESCE(locations.unverified,0) as unverified, COALESCE(completed.corrections,0) as corrections');
    }

    /** @return Builder<AccessCodeRequest> */
    private function issued(CarbonImmutable $start, CarbonImmutable $endExclusive): Builder
    {
        return AccessCodeRequest::query()
            ->join('access_codes', 'access_codes.id', '=', 'access_code_requests.access_code_id')
            ->whereNull('access_codes.permanent_workplace_id')
            ->where('access_code_requests.status', RequestStatus::Approved)
            ->where('access_code_requests.reviewed_at', '>=', $start)
            ->where('access_code_requests.reviewed_at', '<', $endExclusive);
    }

    /** @return Builder<AccessCodeRequest> */
    public function codes(CarbonImmutable $start, CarbonImmutable $endExclusive, Employee $employee, string $view): Builder
    {
        $query = $view === 'pending'
            ? AccessCodeRequest::query()->where('status', RequestStatus::Pending)
                ->where('created_at', '>=', $start)->where('created_at', '<', $endExclusive)
            : $this->issued($start, $endExclusive)
                ->when($view === 'used', fn (Builder $query) => $query->where('access_codes.use_count', '>', 0))
                ->when($view === 'unused', fn (Builder $query) => $query->where('access_codes.use_count', 0))
                ->latest('access_code_requests.reviewed_at');

        return $query->where('access_code_requests.employee_id', $employee->id)
            ->select('access_code_requests.*')
            ->addSelect(['punch_id' => AttendanceRecord::query()->select('id')
                ->whereColumn('attendance_records.access_code_id', 'access_code_requests.access_code_id')
                ->whereColumn('attendance_records.employee_id', 'access_code_requests.employee_id')
                ->notVoided()->limit(1)])
            ->with(['accessCode', 'workplace:id,name', 'reviewer:id,name'])->latest('access_code_requests.id');
    }

    /** @return Builder<AttendanceRecord> */
    private function locations(CarbonImmutable $start, CarbonImmutable $endExclusive): Builder
    {
        return AttendanceRecord::query()->notVoided()->where('source', AttendanceSource::Scan)
            ->where('effective_at', '>=', $start)->where('effective_at', '<', $endExclusive)
            ->where(function (Builder $query): void {
                $query->where(fn (Builder $outside) => $outside->where('geofence_status', GeofenceStatus::Outside)
                    ->where('location_source', LocationSource::Gps))
                    ->orWhere(fn (Builder $unverified) => $unverified->where('geofence_status', GeofenceStatus::Unverified)
                        ->where('location_source', '!=', LocationSource::Simulated));
            });
    }

    /** @return Builder<AttendanceRecord> */
    public function exceptions(CarbonImmutable $start, CarbonImmutable $endExclusive, Employee $employee, string $view): Builder
    {
        return $this->locations($start, $endExclusive)->where('employee_id', $employee->id)
            ->where('geofence_status', $view === 'unverified' ? GeofenceStatus::Unverified : GeofenceStatus::Outside)
            ->with(['workplace:id,name', 'photo'])->latest('effective_at')->latest('id');
    }

    /** @return Builder<CorrectionRequest> */
    private function completed(CarbonImmutable $start, CarbonImmutable $endExclusive): Builder
    {
        $workTime = DB::raw('COALESCE(result.effective_at, original.effective_at, correction_requests.proposed_time)');

        return CorrectionRequest::query()
            ->leftJoin('attendance_records as result', 'result.id', '=', 'correction_requests.resulting_attendance_record_id')
            ->leftJoin('attendance_records as original', 'original.id', '=', 'correction_requests.attendance_record_id')
            ->where('correction_requests.status', RequestStatus::Approved)
            ->where($workTime, '>=', $start)->where($workTime, '<', $endExclusive);
    }

    /** @return Builder<CorrectionRequest> */
    public function corrections(CarbonImmutable $start, CarbonImmutable $endExclusive, Employee $employee): Builder
    {
        return $this->completed($start, $endExclusive)->where('correction_requests.employee_id', $employee->id)
            ->select('correction_requests.*')->with(['attendanceRecord', 'reviewer:id,name'])
            ->latest('correction_requests.reviewed_at')->latest('correction_requests.id');
    }
}
