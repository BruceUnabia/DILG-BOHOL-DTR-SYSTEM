<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewDecisionRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $user = $request->user();

        return Inertia::render('admin/OutsideWork', [
            'records' => OutsideWorkRecord::query()
                ->with(['employee:id,employee_code,full_name', 'reviewer:id,name', 'endorser:id,name'])
                ->when($user->isOfficeAdmin(), fn (Builder $query) => $query->whereHas('employee', fn (Builder $employees) => $employees
                    ->whereNotNull('default_workplace_id')->where('default_workplace_id', $user->workplace_id)))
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
                    'period' => $record->officialBusinessPeriod()->label(),
                    'location' => $record->location,
                    'remarks' => $record->remarks,
                    'status' => $record->status->value,
                    'review_notes' => $record->review_notes,
                    'reviewer' => $record->reviewer?->name,
                    'endorser' => $record->endorser?->name,
                    'endorsed_at' => $record->endorsed_at?->toIso8601String(),
                    'endorsement_notes' => $record->endorsement_notes,
                    'created_at' => $record->created_at?->toIso8601String(),
                ]),
            'filters' => $filters,
        ]);
    }

    public function review(ReviewDecisionRequest $request, OutsideWorkRecord $outsideWork): RedirectResponse
    {
        DB::transaction(function () use ($request, $outsideWork) {
            $reviewer = $request->user();
            $employee = Employee::query()->lockForUpdate()->findOrFail($outsideWork->employee_id);
            abort_unless($reviewer->canAccessWorkplace($employee->default_workplace_id), 404);
            $record = OutsideWorkRecord::query()->lockForUpdate()->findOrFail($outsideWork->id);
            $expected = $reviewer->isOfficeAdmin() ? RequestStatus::Pending : RequestStatus::Endorsed;

            if ($record->status !== $expected) {
                Inertia::flash('toast', ['type' => 'error', 'message' => __('This request is not awaiting your review.')]);

                return;
            }

            $endorse = $reviewer->isOfficeAdmin() && $request->approved();
            $status = match (true) {
                $endorse => RequestStatus::Endorsed,
                $request->approved() => RequestStatus::Approved,
                default => RequestStatus::Rejected,
            };
            $notes = $request->input('notes');
            $record->forceFill([
                'status' => $status,
                ...($endorse
                    ? ['endorsed_by' => $reviewer->id, 'endorsed_at' => now(), 'endorsement_notes' => $notes]
                    : ['reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes]),
            ])->save();

            AuditLog::record('outside_work.'.$status->value, $record, ['status' => $expected->value], [
                'status' => $status->value,
                'notes' => $notes,
            ]);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Official Business request :status.', ['status' => $status->value])]);
        });

        return back();
    }
}
