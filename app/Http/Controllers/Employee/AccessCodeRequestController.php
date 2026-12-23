<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreAccessCodeRequest;
use App\Models\AccessCodeRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AccessCodeRequestController extends Controller
{
    public function __invoke(StoreAccessCodeRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $employee = Employee::query()->where('user_id', $request->user()->id)
                ->where('is_active', true)->lockForUpdate()->firstOrFail();

            if (! $employee->defaultWorkplace?->is_active) {
                throw ValidationException::withMessages(['reason' => 'Ask HR to assign an active workplace first.']);
            }

            if ($employee->completedFieldOfficerDay()) {
                throw ValidationException::withMessages(['reason' => 'Your attendance is already complete for today.']);
            }

            if (in_array(AccessCodeRequest::latestFor($employee)?->displayStatus(), ['pending', 'approved'], true)) {
                throw ValidationException::withMessages(['reason' => 'You already have a pending request or an unused code.']);
            }

            $ticket = AccessCodeRequest::create([
                'employee_id' => $employee->id,
                'user_id' => $employee->user_id,
                'workplace_id' => $employee->default_workplace_id,
                'reason' => $request->validated('reason'),
            ]);

            AuditLog::record('access_code.requested', $ticket, workplaceId: $ticket->workplace_id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Access code requested.']);

        return to_route('dashboard');
    }
}
