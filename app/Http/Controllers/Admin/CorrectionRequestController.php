<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Attendance\ReviewCorrectionRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewDecisionRequest;
use App\Http\Resources\CorrectionRequestResource;
use App\Models\CorrectionRequest;
use App\Services\Attendance\RequestHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CorrectionRequestController extends Controller
{
    public function index(Request $request, RequestHistory $history): Response
    {
        $user = $request->user();
        $page = $history->page($request, CorrectionRequest::query()
            ->with([
                'resultingAttendanceRecord:id,effective_at', 'employee.user:id,role', 'employee.defaultWorkplace:id,name', 'attendanceRecord.workplace',
                'attendanceRecord.timeOut:id,paired_time_in_id,employee_id,workplace_id,effective_at,voided_at',
                'attendanceRecord.pairedTimeIn:id,employee_id,workplace_id,effective_at,voided_at',
                'reviewer:id,name', 'endorser:id,name',
            ])
            ->when($user->isWorkplaceReviewer(), fn (Builder $query) => $query
                ->where(fn (Builder $requests) => $requests->whereNull('attendance_record_id')->orWhereHas('attendanceRecord', fn (Builder $records) => $records->where('workplace_id', $user->workplace_id)))), staff: true);

        return Inertia::render('admin/Corrections', [
            'requests' => CorrectionRequestResource::collection($page['items']),
            'filters' => $page['filters'],
            'reviewCount' => $page['reviewCount'],
            'workplaces' => $page['workplaces'],
        ]);
    }

    public function review(ReviewDecisionRequest $request, CorrectionRequest $correction, ReviewCorrectionRequest $review): RedirectResponse
    {
        try {
            match ($request->validated('decision')) {
                'approve' => $review->approve($correction, $request->user(), $request->validated('notes')),
                'return' => $review->returnToOffice($correction, $request->user(), $request->string('notes')->toString()),
                default => $review->reject($correction, $request->user(), $request->validated('rejection_reason'), $request->validated('notes')),
            };
        } catch (ValidationException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => collect($exception->errors())->flatten()->first()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Correction request :status.', ['status' => $correction->status->value])]);

        return back();
    }
}
