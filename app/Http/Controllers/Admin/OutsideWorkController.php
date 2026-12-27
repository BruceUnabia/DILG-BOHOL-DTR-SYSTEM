<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewDecisionRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OutsideWorkAttachment;
use App\Models\OutsideWorkRecord;
use App\Services\Attendance\OutsideWorkAttachments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OutsideWorkController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['awaiting', ...array_column(RequestStatus::cases(), 'value')])],
            'review' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        if (in_array($filters['status'] ?? null, array_column(OutsideWorkRecord::AWAITING, 'value'), true)) {
            $filters['status'] = 'awaiting';
        }
        $filters['review'] = ($filters['status'] ?? null) === 'awaiting'
            && $user->can('review-attendance-requests') && $request->boolean('review');

        return Inertia::render('admin/OutsideWork', [
            'records' => OutsideWorkRecord::query()
                ->with(['employee:id,user_id,full_name,default_workplace_id', 'employee.defaultWorkplace:id,name', 'employee.user:id,role', 'reviewer:id,name', 'endorser:id,name'])
                ->when($user->can('review-attendance-requests'), fn (Builder $query) => $query->with('attachments:id,outside_work_record_id,name,size'))
                ->when($filters['review'], fn (Builder $query) => $query->awaitingReviewBy($user),
                    fn (Builder $query) => $query->whereHas('employee', fn (Builder $employees) => $employees->withinReviewAssignment($user)))
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $status === 'awaiting'
                    ? $query->whereIn('status', OutsideWorkRecord::AWAITING)
                    : $query->where('status', $status))
                ->latest('work_date')
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (OutsideWorkRecord $record) => [
                    'id' => $record->id,
                    'employee' => $record->employee->full_name,
                    'assigned_office' => $record->employee->defaultWorkplace?->name,
                    'activity_name' => $record->activity_name,
                    'reason' => $record->reason,
                    'work_date' => $record->work_date->toDateString(),
                    'work_end_date' => $record->work_end_date?->toDateString(),
                    'period' => $record->officialBusinessPeriod()->label(),
                    'location' => $record->location,
                    'status' => $record->displayStatus(),
                    'returned' => $record->status === RequestStatus::Returned,
                    'awaiting_hr' => $record->status === RequestStatus::Endorsed,
                    'can_review' => $record->canBeReviewedBy($user),
                    'can_return' => $user->isHumanResources() && $record->status === RequestStatus::Endorsed && $record->canBeReviewedBy($user),
                    'review_notes' => $record->review_notes,
                    'reviewer' => $record->reviewer?->name,
                    'endorser' => $record->endorser?->name,
                    'endorsed_at' => $record->endorsed_at?->toIso8601String(),
                    'endorsement_notes' => $record->endorsement_notes,
                    'created_at' => $record->created_at?->toIso8601String(),
                    'attachments' => $record->relationLoaded('attachments') ? $record->attachments->map->only(['id', 'name', 'size'])->values() : [],
                ]),
            'filters' => $filters,
        ]);
    }

    public function downloadAttachment(Request $request, OutsideWorkRecord $outsideWork, OutsideWorkAttachment $attachment, OutsideWorkAttachments $attachments): StreamedResponse
    {
        $workplace = $outsideWork->employee->default_workplace_id;
        abort_unless($outsideWork->employee()->withinReviewAssignment($request->user())->exists(), 404);
        $response = $attachments->download($attachment);
        AuditLog::record('outside_work.attachment_downloaded', $attachment, newValues: ['request_id' => $outsideWork->id], workplaceId: $workplace);

        return $response;
    }

    public function review(ReviewDecisionRequest $request, OutsideWorkRecord $outsideWork): RedirectResponse
    {
        DB::transaction(function () use ($request, $outsideWork) {
            $reviewer = $request->user();
            $employee = Employee::query()->withinReviewAssignment($reviewer)->lockForUpdate()->findOrFail($outsideWork->employee_id);
            $record = OutsideWorkRecord::query()->lockForUpdate()->findOrFail($outsideWork->id);
            $record->setRelation('employee', $employee);
            $expected = $record->status;

            if (! $record->canBeReviewedBy($reviewer)
                || ($request->validated('decision') === 'return' && $expected !== RequestStatus::Endorsed)) {
                Inertia::flash('toast', ['type' => 'error', 'message' => __('This request is not awaiting your review.')]);

                return;
            }

            $endorse = $reviewer->isWorkplaceReviewer() && $request->approved();
            $status = match (true) {
                $endorse => RequestStatus::Endorsed,
                $request->validated('decision') === 'return' => RequestStatus::Returned,
                $request->approved() => RequestStatus::Approved,
                default => RequestStatus::Rejected,
            };
            $notes = $request->validated('notes');
            $previous = ['status' => $expected->value, 'endorsed_by' => $record->endorsed_by, 'endorsement_notes' => $record->endorsement_notes];
            $record->forceFill([
                'status' => $status,
                ...($endorse
                    ? ['endorsed_by' => $reviewer->id, 'endorsed_at' => now(), 'endorsement_notes' => $notes]
                    : ['reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes]),
            ])->save();

            AuditLog::record('outside_work.'.$status->value, $record, $previous, [
                'status' => $status->value,
                'notes' => $notes,
            ]);
            Inertia::flash('toast', ['type' => 'success', 'message' => $endorse
                ? __('Official Business request sent to HR for final approval.')
                : __('Official Business request :status.', ['status' => $status->value])]);
        });

        return back();
    }
}
