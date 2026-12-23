<?php

namespace App\Services\Attendance;

use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AccessCodeMonitoring
{
    public const STATUSES = ['issued', 'pending', 'active', 'used', 'expired', 'revoked', 'rejected'];

    /** @param array<string,mixed> $filters */
    public function requests(array $filters): Builder
    {
        $punch = AttendanceRecord::query()->notVoided()
            ->whereColumn('attendance_records.access_code_id', 'r.access_code_id')
            ->whereColumn('attendance_records.employee_id', 'r.employee_id')
            ->select('id')->orderBy('id')->limit(1);

        $tickets = DB::table('access_code_requests as r')
            ->join('employees as e', 'e.id', '=', 'r.employee_id')
            ->leftJoin('workplaces as office', 'office.id', '=', 'e.default_workplace_id')
            ->join('workplaces as w', 'w.id', '=', 'r.workplace_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'r.reviewed_by')
            ->leftJoin('access_codes as c', 'c.id', '=', 'r.access_code_id')
            ->whereNull('c.permanent_workplace_id')
            ->where('r.created_at', '>=', CarbonImmutable::parse($filters['date_from']))
            ->where('r.created_at', '<', CarbonImmutable::parse($filters['date_to'])->addDay())
            ->when($filters['workplace_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('r.workplace_id', $id))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('r.employee_id', $id))
            ->when($filters['reviewer_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('r.reviewed_by', $id))
            ->when(filled($filters['search'] ?? null), function (Builder $query) use ($filters): void {
                $term = trim($filters['search']);
                $number = ltrim($term, '#');
                $query->where(function (Builder $match) use ($term, $number): void {
                    $match->where('e.full_name', 'like', "%{$term}%")->orWhere('e.employee_code', 'like', "%{$term}%");
                    if (ctype_digit($number)) {
                        $match->orWhere('r.id', $number);
                    }
                });
            })
            ->select(['r.id', 'r.employee_id', 'r.user_id', 'r.workplace_id', 'r.created_at', 'r.reviewed_at',
                'e.full_name', 'e.employee_code', 'office.name as assigned_office', 'w.name as workplace', 'reviewer.name as reviewer'])
            ->selectSub($punch, 'punch_id')
            ->selectRaw("CASE WHEN r.status <> 'approved' THEN r.status
                WHEN c.id IS NULL OR c.revoked_at IS NOT NULL THEN 'revoked'
                WHEN c.use_count > 0 THEN 'used'
                WHEN c.expires_at <= ? THEN 'expired'
                ELSE 'active' END AS code_status", [now()]);

        $query = DB::query()->fromSub($tickets, 'tickets');
        $status = $filters['status'] ?? null;
        if ($status === 'issued') {
            $query->whereIn('code_status', ['active', 'used', 'expired', 'revoked']);
        } elseif ($status) {
            $query->where('code_status', $status);
        }

        return match ($filters['outcome'] ?? null) {
            'recorded' => $query->whereNotNull('punch_id'),
            'no_punch' => $query->where('code_status', 'used')->whereNull('punch_id'),
            'unused' => $query->whereIn('code_status', ['active', 'expired', 'revoked'])->whereNull('punch_id'),
            default => $query,
        };
    }

    public function counts(Builder $query): Builder
    {
        return $query->selectRaw("COUNT(*) as total, COUNT(DISTINCT employee_id) as requesters,
            COUNT(CASE WHEN code_status IN ('active','used','expired','revoked') THEN 1 END) as issued,
            COUNT(CASE WHEN code_status = 'pending' THEN 1 END) as pending,
            COUNT(CASE WHEN code_status = 'active' THEN 1 END) as active,
            COUNT(CASE WHEN code_status = 'used' THEN 1 END) as used,
            COUNT(CASE WHEN code_status = 'expired' THEN 1 END) as expired,
            COUNT(CASE WHEN code_status = 'revoked' THEN 1 END) as revoked,
            COUNT(CASE WHEN code_status = 'rejected' THEN 1 END) as rejected");
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function results(Builder $query, array $filters): array
    {
        $tab = $filters['tab'];
        $sort = $filters['sort'];
        $direction = $filters['direction'];
        if ($tab === 'history') {
            $rows = AccessCodeRequest::query()->fromSub($query, 'access_code_requests')
                ->with(['employee:id,user_id', 'employee.user:id,profile_picture_path'])
                ->orderBy($sort, $direction)->orderByDesc('id')->paginate(20)->withQueryString()
                ->through(fn (AccessCodeRequest $ticket) => [
                    ...$ticket->only(['id', 'employee_id', 'employee_code', 'full_name', 'assigned_office', 'workplace', 'reviewer', 'code_status', 'punch_id']),
                    'created_at' => $ticket->created_at->toIso8601String(),
                    'avatar' => $ticket->requesterAvatar(),
                ]);

            return $rows->toArray();
        }

        $keys = $tab === 'employees' ? ['employee_id', 'employee_code', 'full_name', 'assigned_office'] : ['workplace_id', 'workplace'];

        return $this->counts($query->select($keys))->groupBy(...$keys)
            ->orderBy($sort, $direction)->orderBy($keys[0])->paginate(20)->withQueryString()->toArray();
    }
}
