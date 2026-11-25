<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreOutsideWorkRequest;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OutsideWorkController extends Controller
{
    public function index(Request $request): Response
    {
        $employee = $this->employee($request);

        return Inertia::render('employee/OutsideWork', [
            'records' => $employee->outsideWorkRecords()
                ->latest('work_date')
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(fn (OutsideWorkRecord $record) => [
                    'id' => $record->id,
                    'activity_name' => $record->activity_name,
                    'reason' => $record->reason,
                    'work_date' => $record->work_date->toDateString(),
                    'start_time' => substr($record->start_time, 0, 5),
                    'end_time' => substr($record->end_time, 0, 5),
                    'location' => $record->location,
                    'remarks' => $record->remarks,
                    'status' => $record->status->value,
                    'review_notes' => $record->review_notes,
                ]),
            'today' => today()->toDateString(),
        ]);
    }

    public function store(StoreOutsideWorkRequest $request): RedirectResponse
    {
        $this->employee($request)->outsideWorkRecords()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Outside work submitted for review.')]);

        return to_route('outside-work.index');
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if($employee === null, 403);

        return $employee;
    }
}
