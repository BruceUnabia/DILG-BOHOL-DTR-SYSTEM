<?php

namespace App\Services\Attendance;

use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Models\CorrectionRequest;
use App\Models\OutsideWorkRecord;
use App\Models\Workplace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class RequestHistory
{
    /**
     * @template T of CorrectionRequest|OutsideWorkRecord
     *
     * @param  Builder<T>  $query
     * @return array{items: LengthAwarePaginator<int,T>, filters: array<string,mixed>, reviewCount: int|null, workplaces: mixed}
     */
    public function page(Request $request, Builder $query, bool $staff = false): array
    {
        $user = $request->user();
        $corrections = $query->getModel() instanceof CorrectionRequest;
        $canReview = $staff && $user->can('review-attendance-requests');
        $hr = $staff && $user->isHumanResources();
        $filters = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            ...(! $staff ? ['recent' => ['nullable', 'boolean'], 'request_id' => ['nullable', 'integer', 'min:1']] : []),
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), 'after_or_equal:date_from')],
            'status' => ['nullable', $staff && $corrections ? Rule::enum(RequestStatus::class) : Rule::in(['awaiting', ...array_column(RequestStatus::cases(), 'value')])],
            ...($corrections ? ['correction_type' => ['nullable', Rule::enum(CorrectionType::class)]] : []),
            ...($staff && $corrections ? ['record' => ['nullable', 'integer', 'min:1']] : []),
            ...($staff ? ['search' => ['nullable', 'string', 'max:100'], 'review' => ['nullable', 'boolean']] : []),
            ...($hr ? ['workplace_id' => ['nullable', 'integer', 'exists:workplaces,id']] : []),
        ]);
        if (! $corrections && in_array($filters['status'] ?? null, array_column(OutsideWorkRecord::AWAITING, 'value'), true)) {
            $filters['status'] = 'awaiting';
        }
        $review = $canReview && $request->boolean('review');
        if (isset($filters['request_id'])) {
            $query->whereKey($filters['request_id']);
        }
        if ($filters['recent'] ?? false) {
            $query->where('reviewed_at', '>=', now()->subWeek())->latest('reviewed_at');
        }
        $filters['review'] = $review;
        if ($review) {
            $filters['status'] = $corrections ? null : 'awaiting';
        }
        $reviewCount = $canReview ? (clone $query)->awaitingReviewBy($user)->count() : null;
        if ($review) {
            $query->awaitingReviewBy($user);
        } elseif ($staff) {
            $query->whereHas('employee', fn (Builder $employees) => $employees->withinReviewAssignment($user));
        }

        $search = $filters['search'] ?? '';
        if ($search !== '') {
            $query->whereHas('employee', fn (Builder $employees) => $employees
                ->where(fn (Builder $match) => $match->whereLike('full_name', "%{$search}%")->orWhereLike('employee_code', "%{$search}%")));
        }
        if ($office = $filters['workplace_id'] ?? null) {
            $query->whereRelation('employee', 'default_workplace_id', $office);
        }
        if ($status = $filters['status'] ?? null) {
            $query->whereIn('status', $status === 'awaiting' ? OutsideWorkRecord::AWAITING : [$status]);
        }
        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;
        if ($corrections) {
            $query->when($filters['record'] ?? null, fn (Builder $rows, int|string $id) => $rows->where('attendance_record_id', $id))
                ->when($filters['correction_type'] ?? null, fn (Builder $rows, string $type) => $rows->where('type', $type));
            if ($from || $to) {
                $dates = CorrectionRequest::query()->forWorkDates(
                    $from ? Carbon::parse($from)->startOfDay() : null,
                    $to ? Carbon::parse($to)->startOfDay()->addDay() : null,
                );
                $query->whereIn('correction_requests.id', $dates->select('correction_requests.id'));
            }
        } else {
            $query->when($from, fn (Builder $rows, string $date) => $rows->whereRaw('COALESCE(work_end_date, work_date) >= ?', [$date]))
                ->when($to, fn (Builder $rows, string $date) => $rows->where('work_date', '<=', $date));
        }

        $direction = $review ? 'asc' : 'desc';
        $query->orderBy('created_at', $direction)->orderBy('id', $direction);
        $perPage = $staff ? 25 : 10;
        $total = $query->toBase()->getCountForPagination();
        $page = min(max(1, $request->integer('page')), max(1, (int) ceil($total / $perPage)));

        return [
            'items' => $query->paginate($perPage, page: $page, total: $total)->withQueryString(),
            'filters' => $filters,
            'reviewCount' => $reviewCount,
            'workplaces' => $hr ? Workplace::query()->orderBy('name')->get(['id', 'name']) : [],
        ];
    }
}
