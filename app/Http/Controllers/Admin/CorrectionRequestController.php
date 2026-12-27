<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Attendance\ReviewCorrectionRequest;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewDecisionRequest;
use App\Http\Resources\CorrectionRequestResource;
use App\Models\CorrectionRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CorrectionRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'review' => ['nullable', 'boolean'],
            'record' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(RequestStatus::class)],
        ]);
        $user = $request->user();
        $filters['review'] = $user->can('review-attendance-requests') && $request->boolean('review');

        return Inertia::render('admin/Corrections', [
            'requests' => CorrectionRequestResource::collection(
                CorrectionRequest::query()
                    ->with(['employee.user:id,role', 'employee.defaultWorkplace:id,name', 'attendanceRecord.workplace', 'reviewer:id,name', 'endorser:id,name'])
                    ->when($filters['review'], fn (Builder $query) => $query->awaitingReviewBy($user),
                        fn (Builder $query) => $query->whereHas('employee', fn (Builder $employees) => $employees->withinReviewAssignment($user)))
                    ->when($user->isWorkplaceReviewer(), fn (Builder $query) => $query
                        ->where(fn (Builder $requests) => $requests->whereNull('attendance_record_id')->orWhereHas('attendanceRecord', fn (Builder $records) => $records->where('workplace_id', $user->workplace_id))))
                    ->when($filters['record'] ?? null, fn (Builder $query, int|string $id) => $query->where('attendance_record_id', $id))
                    ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                    ->latest('id')
                    ->paginate(25)
                    ->withQueryString(),
            ),
            'filters' => $filters,
        ]);
    }

    public function review(ReviewDecisionRequest $request, CorrectionRequest $correction, ReviewCorrectionRequest $review): RedirectResponse
    {
        try {
            match ($request->validated('decision')) {
                'approve' => $review->approve($correction, $request->user(), $request->validated('notes')),
                'return' => $review->returnToOffice($correction, $request->user(), $request->string('notes')->toString()),
                default => $review->reject($correction, $request->user(), $request->validated('notes')),
            };
        } catch (ValidationException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => collect($exception->errors())->flatten()->first()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Correction request :status.', ['status' => $correction->status->value])]);

        return back();
    }
}
