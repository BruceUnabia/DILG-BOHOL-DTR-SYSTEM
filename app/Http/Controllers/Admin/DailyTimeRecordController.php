<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\DailyTimeRecordRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Workplace;
use App\Services\Attendance\DailyTimeRecord;
use App\Services\Attendance\Form48Workbook;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class DailyTimeRecordController extends Controller
{
    public function index(DailyTimeRecordRequest $request, DailyTimeRecord $report): Response
    {
        [$employeeId, $workplaceId, $start, $end] = $this->filters($request);
        $isHr = $request->user()->isHumanResources();
        $canReviewAll = ! $request->user()->isOfficeAdmin();
        $employees = $this->employees($request, $workplaceId);
        $reports = $employeeId === null && ! $canReviewAll ? null : (clone $employees)
            ->when($employeeId, fn (Builder $query) => $query->whereKey($employeeId))
            ->orderBy('full_name')->orderBy('id')->paginate(10)->withQueryString();
        if ($reports !== null) {
            $rows = $report->employeeRows($reports->getCollection(), $start, $end, $workplaceId, includeEvidence: $request->user()->can('monitor-attendance'));
            $reports->setCollection(collect($rows)->map(function (array $result) use ($isHr): array {
                [$employee, $days, $isFieldOfficer] = $result;

                return [
                    'id' => $employee->id,
                    'name' => $employee->full_name,
                    'code' => $employee->employee_code,
                    'canDownload' => $isHr || ! $isFieldOfficer,
                    'rows' => $days,
                ];
            }));
        }

        return Inertia::render('admin/DailyTimeRecord', [
            'employees' => $this->employees($request, $request->user()->isOfficeAdmin() ? $workplaceId : null)
                ->orderBy('full_name')->get(['id', 'full_name', 'employee_code', 'default_workplace_id']),
            'workplaces' => $canReviewAll ? Workplace::query()->orderBy('name')->get(['id', 'name']) : [],
            'canReviewAll' => $canReviewAll,
            'canDownloadWorkbook' => $isHr,
            'filters' => [
                'employee_id' => $employeeId,
                'workplace_id' => $canReviewAll ? $workplaceId : null,
                'date_from' => $start->toDateString(),
                'date_to' => $end->toDateString(),
            ],
            'reports' => $reports,
            'period' => $report->periodLabel($start, $end),
            'certification' => DailyTimeRecord::CERTIFICATION,
        ]);
    }

    public function download(DailyTimeRecordRequest $request, DailyTimeRecord $report, Form48Workbook $workbook): HttpResponse
    {
        [$employeeId, $workplaceId, $start, $end] = $this->filters($request);
        $format = $request->validate(['format' => ['nullable', Rule::in(['csv', 'xlsx', 'print'])]])['format'] ?? 'csv';
        abort_if($format === 'xlsx' && ! $request->user()->isHumanResources(), 403);
        if ($employeeId === null && ($request->user()->isOfficeAdmin() || $format === 'print')) {
            throw ValidationException::withMessages(['employee_id' => 'Choose an employee.']);
        }

        $employees = $this->employees($request, $workplaceId)->with('defaultWorkplace:id,name')->orderBy('id');
        $employee = $employeeId === null ? null : (clone $employees)->findOrFail($employeeId);
        if (! $request->user()->isHumanResources()) {
            abort_if($employee?->attendanceRole() === UserRole::FieldOfficer, 403);
            $employees->whereDoesntHave('user', fn (Builder $users) => $users->where('role', UserRole::FieldOfficer));
        }
        $period = $report->periodLabel($start, $end);
        $filename = sprintf('DTR-%s-%s-to-%s.%s', $employee ? Str::slug($employee->employee_code) : 'all', $start->toDateString(), $end->toDateString(), $format);
        $headers = ['Cache-Control' => 'private, no-store'];
        $selection = $employee === null ? $employees->lazyById(100) : [$employee];

        if ($format === 'print') {
            $response = $report->printResponse($request, $employee, $start, $end, $workplaceId);
        } elseif ($format === 'xlsx') {
            $path = $workbook->create($selection, $report, $start, $end, $workplaceId);
            $response = response()->download($path, $filename, $headers + [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } else {
            $records = $employee === null
                ? $report->consolidatedCsv($selection, $start, $end, $workplaceId)
                : $report->csv($employee->full_name, $period, $report->rows($employee, $start, $end, $workplaceId));
            $response = $report->downloadCsv($records, $filename);
        }

        AuditLog::record('dtr.exported', $employee, newValues: [
            'format' => $format,
            'employee_id' => $employeeId,
            'workplace_id' => $workplaceId,
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
        ], workplaceId: $workplaceId);

        return $response;
    }

    /** @return array{?int, ?int, CarbonImmutable, CarbonImmutable} */
    private function filters(DailyTimeRecordRequest $request): array
    {
        $filters = $request->validate([
            'employee_id' => ['nullable', 'integer'],
            'workplace_id' => ['nullable', 'integer', 'exists:workplaces,id'],
        ]);

        [$start, $end] = $request->dateRange(includeRestOfMonth: ! $request->user()->isOfficeAdmin());

        $workplaceId = $request->user()->isOfficeAdmin() ? $request->user()->workplace_id : ($request->integer('workplace_id') ?: null);
        $employeeId = isset($filters['employee_id']) ? (int) $filters['employee_id'] : null;
        if ($employeeId !== null) {
            if (! $request->user()->isOfficeAdmin() && ! $this->employees($request, $workplaceId)->whereKey($employeeId)->exists()) {
                throw ValidationException::withMessages(['employee_id' => 'Choose an employee assigned to the selected workplace.']);
            }
            $this->employees($request, $workplaceId)->whereKey($employeeId)->firstOrFail();
        }

        return [$employeeId, $workplaceId, $start, $end];
    }

    /** @return Builder<Employee> */
    private function employees(Request $request, ?int $workplaceId): Builder
    {
        return Employee::query()->when($workplaceId !== null || $request->user()->isOfficeAdmin(),
            fn (Builder $query) => $query->whereNotNull('default_workplace_id')->where('default_workplace_id', $workplaceId));
    }
}
