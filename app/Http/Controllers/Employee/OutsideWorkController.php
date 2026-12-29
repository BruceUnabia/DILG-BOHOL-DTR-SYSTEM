<?php

namespace App\Http\Controllers\Employee;

use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreOutsideWorkRequest;
use App\Http\Requests\Attendance\UpdateOutsideWorkAttachmentsRequest;
use App\Models\Employee;
use App\Models\OutsideWorkAttachment;
use App\Models\OutsideWorkRecord;
use App\Services\Attendance\OutsideWorkAttachments;
use App\Services\Attendance\RequestHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OutsideWorkController extends Controller
{
    public function index(Request $request, RequestHistory $history): Response
    {
        $employee = $this->employee($request);

        $page = $history->page($request, $employee->outsideWorkRecords()->getQuery()->with('attachments:id,outside_work_record_id,name,size'));

        return Inertia::render('employee/OutsideWork', [
            'filters' => $page['filters'],
            'periods' => array_map(fn (OfficialBusinessPeriod $period) => [
                'value' => $period->value, 'label' => $period->label(),
            ], [OfficialBusinessPeriod::WholeDay, OfficialBusinessPeriod::Morning, OfficialBusinessPeriod::Afternoon]),
            'records' => $page['items']->through(fn (OutsideWorkRecord $record) => [
                'id' => $record->id,
                'activity_name' => $record->activity_name,
                'reason' => $record->reason,
                ...$record->employeeProgress($employee->attendanceRole()),
                'created_at' => $record->created_at?->toIso8601String(),
                'work_date' => $record->work_date->toDateString(),
                'work_end_date' => $record->work_end_date?->toDateString(),
                'period' => $record->officialBusinessPeriod()->label(),
                'location' => $record->location,
                'status' => $record->displayStatus(),
                'awaiting_hr' => $record->status === RequestStatus::Endorsed,
                'can_update_files' => $record->status === RequestStatus::Pending,
                'attachments' => $record->attachments->map->only(['id', 'name', 'size'])->values(),
                'attachment_version' => OutsideWorkAttachments::version($record->attachments->modelKeys()),
            ]),
            'today' => today()->toDateString(),
        ]);
    }

    public function store(StoreOutsideWorkRequest $request, OutsideWorkAttachments $attachments): RedirectResponse
    {
        $employee = $this->employee($request);
        $record = $attachments->submit($employee, $request->safe()->except('attachments'), $request->file('attachments', []));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Official Business submitted for '.$record->work_date->format('M j, Y').'. '.RequestStatus::Pending->reviewStage($employee->attendanceRole(), true).'.',
            'requestUrl' => route('outside-work.index', ['request_id' => $record->id], false),
        ]);

        return to_route('outside-work.index', Arr::only($request->query(), ['page', 'date_from', 'date_to', 'status', 'correction_type', 'request_id']));
    }

    public function replaceAttachments(UpdateOutsideWorkAttachmentsRequest $request, OutsideWorkRecord $outsideWork, OutsideWorkAttachments $attachments): RedirectResponse
    {
        $employee = $this->employee($request);
        abort_unless($outsideWork->employee_id === $employee->id, 404);
        $attachments->replace($employee, $outsideWork, $request->string('attachment_version')->toString(), $request->validated('keep_attachment_ids', []), $request->file('attachments', []));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Supporting files updated.')]);

        return to_route('outside-work.index', Arr::only($request->query(), ['page', 'date_from', 'date_to', 'status', 'correction_type', 'request_id']));
    }

    public function downloadAttachment(Request $request, OutsideWorkRecord $outsideWork, OutsideWorkAttachment $attachment, OutsideWorkAttachments $attachments): StreamedResponse
    {
        abort_unless($outsideWork->employee_id === $this->employee($request)->id, 404);

        return $attachments->download($attachment);
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if($employee === null, 403);

        return $employee;
    }
}
