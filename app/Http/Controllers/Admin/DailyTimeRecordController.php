<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\Attendance\DailyTimeRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailyTimeRecordController extends Controller
{
    public function index(Request $request, DailyTimeRecord $report): Response
    {
        $employees = $this->employees($request);
        $selection = $request->filled('employee_id') ? $this->selection($request) : null;

        return Inertia::render('admin/DailyTimeRecord', [
            'employees' => $employees->orderBy('full_name')->get(['id', 'full_name', 'employee_code']),
            'selection' => $selection ? [
                'employee_id' => $selection[0]->id,
                'name' => $selection[0]->full_name,
                'date_from' => $selection[1]->toDateString(),
                'date_to' => $selection[2]->toDateString(),
                'period' => $report->periodLabel($selection[1], $selection[2]),
                'rows' => $report->rows(...$selection, workplaceId: $request->user()->isOfficeAdmin() ? $request->user()->workplace_id : null),
            ] : null,
            'certification' => DailyTimeRecord::CERTIFICATION,
            'today' => today()->toDateString(),
        ]);
    }

    public function download(Request $request, DailyTimeRecord $report): StreamedResponse
    {
        [$employee, $start, $end] = $this->selection($request);
        $rows = $report->rows($employee, $start, $end, $request->user()->isOfficeAdmin() ? $request->user()->workplace_id : null);
        $period = $report->periodLabel($start, $end);
        $filename = sprintf('DTR-%s-%s-to-%s.csv', Str::slug($employee->employee_code), $start->toDateString(), $end->toDateString());

        return response()->streamDownload(function () use ($report, $employee, $period, $rows) {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new RuntimeException('Could not open the DTR CSV stream.');
            }
            fwrite($output, "\xEF\xBB\xBF");

            foreach ($report->csv($employee->full_name, $period, $rows) as $row) {
                fputcsv($output, $row, escape: '');
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** @return array{Employee, CarbonImmutable, CarbonImmutable} */
    private function selection(Request $request): array
    {
        $filters = $request->validate([
            'employee_id' => ['required', 'integer'],
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $start = CarbonImmutable::parse($filters['date_from']);
        $end = CarbonImmutable::parse($filters['date_to']);

        if ($start->diffInDays($end) > 30) {
            throw ValidationException::withMessages(['date_to' => 'Choose a date range of up to 31 days.']);
        }

        return [$this->employees($request)->whereKey($filters['employee_id'])->firstOrFail(), $start, $end];
    }

    /** @return Builder<Employee> */
    private function employees(Request $request): Builder
    {
        $user = $request->user();

        return Employee::query()->when($user->isOfficeAdmin(), fn (Builder $query) => $query->where('default_workplace_id', $user->workplace_id));
    }
}
