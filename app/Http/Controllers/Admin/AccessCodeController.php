<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewAccessCodeRequest;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AccessCodeUse;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Services\Attendance\AccessCodeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccessCodeController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $workplace = $request->integer('workplace') ?: null;
        $history = $request->boolean('history');
        $tickets = AccessCodeRequest::query()->forReviewer($user)
            ->when($workplace, fn (Builder $query) => $query->where('workplace_id', $workplace));

        $pendingCount = (clone $tickets)->where('status', RequestStatus::Pending)->count();
        $page = max(1, $request->integer('page'));
        if (! $history) {
            $page = min($page, max(1, (int) ceil($pendingCount / 15)));
        }

        return Inertia::render('admin/access-codes/Index', [
            'history' => $history,
            'workplace' => $workplace,
            'validHours' => config()->integer('dtr.access_code_ttl_hours'),
            'pendingCount' => $pendingCount,
            'requests' => $tickets->with(['employee:id,user_id,full_name,employee_code,default_workplace_id', 'employee.defaultWorkplace:id,name', 'employee.user:id,profile_picture_path', 'workplace:id,name', 'reviewer:id,name', 'accessCode'])
                ->where('status', $history ? '!=' : '=', RequestStatus::Pending)
                ->when($history, fn (Builder $query) => $query->latest('reviewed_at')->latest('id'), fn (Builder $query) => $query->oldest('id'))
                ->paginate(15, page: $page, total: $history ? null : $pendingCount)->withQueryString()
                ->through(fn (AccessCodeRequest $ticket) => [
                    'id' => $ticket->id,
                    'employee' => $ticket->employee->full_name,
                    'avatar' => $ticket->requesterAvatar(),
                    'employee_code' => $ticket->employee->employee_code,
                    'assigned_office' => $ticket->employee->defaultWorkplace?->name,
                    'workplace' => $ticket->workplace->name,
                    'reason' => $ticket->reason,
                    'created_at' => $ticket->created_at->toIso8601String(),
                    'status' => $ticket->displayStatus(),
                    'reviewer' => $ticket->reviewer?->name,
                    'reviewed_at' => $ticket->reviewed_at?->toIso8601String(),
                    'notes' => $ticket->review_notes,
                    'code_id' => $ticket->accessCode?->id,
                ]),
        ]);
    }

    public function review(ReviewAccessCodeRequest $request, AccessCodeRequest $accessRequest, AccessCodeService $codes): RedirectResponse
    {
        $user = $request->user();
        $approved = $request->validated('decision') === 'approve';

        DB::transaction(function () use ($accessRequest, $request, $codes, $user, $approved) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($accessRequest->employee_id);
            $ticket = AccessCodeRequest::query()->forReviewer($user)->lockForUpdate()->findOrFail($accessRequest->id);
            abort_unless($user->canAccessWorkplace($ticket->workplace_id) && $user->canAccessWorkplace($employee->default_workplace_id), 404);

            if ($ticket->status !== RequestStatus::Pending) {
                throw ValidationException::withMessages(['decision' => 'Another reviewer already handled this request.']);
            }

            if ($approved && (! $ticket->workplace->is_active || ! $employee->is_active || ! $employee->user?->is_active
                || $employee->user_id !== $ticket->user_id || $employee->default_workplace_id !== $ticket->workplace_id)) {
                throw ValidationException::withMessages(['decision' => 'The account or workplace assignment changed. Reject this request and ask the employee to submit a new one.']);
            }

            if ($approved && $employee->completedFieldOfficerDay()) {
                throw ValidationException::withMessages(['decision' => 'Attendance is already complete for today. Reject this request.']);
            }

            $code = $approved ? $codes->generate($ticket, $user) : null;
            $ticket->forceFill([
                'status' => $approved ? RequestStatus::Approved : RequestStatus::Rejected,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_notes' => $request->validated('notes'),
                'access_code_id' => $code?->id,
            ])->save();

            AuditLog::record('access_code.'.$ticket->status->value, $ticket, newValues: [
                'employee_id' => $employee->id,
                'access_code_id' => $code?->id,
                'expires_at' => $code?->expires_at?->toIso8601String(),
            ], workplaceId: $ticket->workplace_id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $approved ? 'Code sent to the employee’s attendance page.' : 'Request rejected.']);

        $filters = $request->only('workplace');
        if ($request->integer('page') > 1) {
            $filters['page'] = $request->integer('page');
        }

        return to_route('admin.access-codes.index', $filters);
    }

    public function show(Request $request, AccessCode $accessCode): Response
    {
        $user = $request->user();
        $this->authorizeCode($user, $accessCode);

        $record = $user->isHumanResources() && $accessCode->accessRequest
            ? AttendanceRecord::query()
                ->where('access_code_id', $accessCode->id)
                ->where('employee_id', $accessCode->accessRequest->employee_id)
                ->first()
            : null;

        return Inertia::render('admin/access-codes/Show', [
            'accessCode' => [
                'id' => $accessCode->id,
                'employee' => $accessCode->accessRequest?->employee->full_name,
                'avatar' => $accessCode->accessRequest?->requesterAvatar(),
                'label' => $accessCode->label,
                'workplace' => $accessCode->workplace->name,
                'created_by' => $accessCode->creator?->name,
                'expires_at' => $accessCode->expires_at?->toIso8601String(),
                'revoked_at' => $accessCode->revoked_at?->toIso8601String(),
                'status' => $accessCode->accessRequest?->displayStatus() ?? 'retired',
            ],
            ...($user->isHumanResources() ? [
                'attendance' => $record ? [
                    'id' => $record->id,
                    'transaction' => $record->transaction_number,
                    'type' => $record->type->label(),
                    'recorded_at' => $record->recorded_at->toIso8601String(),
                    'voided' => $record->voided_at !== null,
                ] : null,
                'checks' => $accessCode->uses()
                    ->with('employee:id,employee_code,full_name')
                    ->latest('id')->limit(100)->get()
                    ->map(fn (AccessCodeUse $use) => [
                        'id' => $use->id,
                        'employee' => $use->employee ? $use->employee->employee_code.' - '.$use->employee->full_name : null,
                        'result' => $use->result->value,
                        'ip_address' => $use->ip_address,
                        'created_at' => $use->created_at->toIso8601String(),
                    ]),
            ] : []),
        ]);
    }

    public function revoke(Request $request, AccessCode $accessCode, AccessCodeService $accessCodes): RedirectResponse
    {
        DB::transaction(function () use ($request, $accessCode, $accessCodes) {
            $code = AccessCode::query()->lockForUpdate()->findOrFail($accessCode->id);
            $this->authorizeCode($request->user(), $code);
            if ($code->accessRequest !== null) {
                abort_unless($code->accessRequest()->forReviewer($request->user())->exists(), 404);
            }
            if (! $code->isActive() || $code->use_count > 0) {
                throw ValidationException::withMessages(['code' => 'This code is no longer available.']);
            }

            $accessCodes->revoke($code, $request->user());
            AuditLog::record('access_code.revoked', $code, newValues: ['revoked_at' => $code->revoked_at?->toIso8601String()]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Access code revoked.']);

        return back();
    }

    private function authorizeCode(User $user, AccessCode $code): void
    {
        abort_unless($code->permanent_workplace_id === null && $user->canAccessWorkplace($code->workplace_id)
            && (! $user->isClusterHead() || $code->accessRequest()->forReviewer($user)->exists()), 404);
    }
}
