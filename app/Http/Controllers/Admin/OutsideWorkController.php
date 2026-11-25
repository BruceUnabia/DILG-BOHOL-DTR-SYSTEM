<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewDecisionRequest;
use App\Models\AuditLog;
use App\Models\OutsideWorkRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OutsideWorkController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(RequestStatus::class)],
        ]);

        return Inertia::render('admin/OutsideWork', [
            'records' => OutsideWorkRecord::query()
                ->with(['employee:id,employee_code,full_name', 'reviewer:id,name'])
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                ->latest('work_date')
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (OutsideWorkRecord $record) => [
                    'id' => $record->id,
                    'employee' => $record->employee->employee_code.' - '.$record->employee->full_name,
                    'activity_name' => $record->activity_name,
                    'reason' => $record->reason,
                    'work_date' => $record->work_date->toDateString(),
                    'start_time' => substr($record->start_time, 0, 5),
                    'end_time' => substr($record->end_time, 0, 5),
                    'location' => $record->location,
                    'remarks' => $record->remarks,
                    'status' => $record->status->value,
                    'review_notes' => $record->review_notes,
                    'reviewer' => $record->reviewer?->name,
                    'created_at' => $record->created_at?->toIso8601String(),
                ]),
            'filters' => $filters,
        ]);
    }

    public function review(ReviewDecisionRequest $request, OutsideWorkRecord $outsideWork): RedirectResponse
    {
        if ($outsideWork->status !== RequestStatus::Pending) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This request has already been reviewed.')]);

            return back();
        }

        $outsideWork->forceFill([
            'status' => $request->approved() ? RequestStatus::Approved : RequestStatus::Rejected,
            'reviewed_by' => $request->user()?->id,
            'reviewed_at' => now(),
            'review_notes' => $request->input('notes'),
        ])->save();

        AuditLog::record('outside_work.'.$outsideWork->status->value, $outsideWork, ['status' => 'pending'], [
            'status' => $outsideWork->status->value,
            'notes' => $outsideWork->review_notes,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Outside work request :status.', ['status' => $outsideWork->status->value])]);

        return back();
    }
}
