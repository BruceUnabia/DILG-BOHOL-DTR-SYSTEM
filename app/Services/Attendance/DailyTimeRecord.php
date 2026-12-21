<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceType;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailyTimeRecord
{
    public const CERTIFICATION = 'I certify on my honor that the above is a true and correct report of the hours of work performed, record of which was made daily at the time of arrival and departure from office.';

    /**
     * @return list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>
     */
    public function rows(Employee $employee, CarbonImmutable $start, CarbonImmutable $end, ?int $workplaceId = null): array
    {
        return $this->employeeRows([$employee], $start, $end, $workplaceId)->current()[1];
    }

    /**
     * @param  iterable<Employee>  $employees
     * @return Generator<int, array{Employee, list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>, bool}>
     */
    public function employeeRows(iterable $employees, CarbonImmutable $start, CarbonImmutable $end, ?int $workplaceId = null, bool $includeEvidence = false): Generator
    {
        $employees = LazyCollection::make(function () use ($employees): Generator {
            foreach ($employees as $employee) {
                yield $employee;
            }
        });

        foreach ($employees->chunk(100) as $batch) {
            $ids = $batch->map(fn (Employee $employee) => $employee->id)->values()->all();
            $fieldOfficerIds = Employee::query()->whereKey($ids)
                ->whereRelation('user', 'role', UserRole::FieldOfficer)->pluck('id')->flip();
            $punches = AttendanceRecord::query()->whereIn('employee_id', $ids)->notVoided()
                ->when($includeEvidence, fn (Builder $query) => $query->with(['photo', 'workplace:id,name']))
                ->when($workplaceId !== null, fn ($query) => $query->where('workplace_id', $workplaceId))
                ->where('effective_at', '>=', $start)->where('effective_at', '<', $end->addDay())
                ->orderBy('effective_at')->orderBy('id')->get()
                ->groupBy(['employee_id', fn (AttendanceRecord $record) => $record->effective_at->toDateString()]);
            $business = OutsideWorkRecord::query()->whereIn('employee_id', $ids)
                ->where('status', RequestStatus::Approved)
                ->where('work_date', '<', $end->addDay()->toDateString())
                ->where(fn ($query) => $query->where('work_date', '>=', $start->toDateString())
                    ->orWhere('work_end_date', '>=', $start->toDateString()))
                ->orderBy('id')->get()
                ->groupBy('employee_id');

            foreach ($batch as $employee) {
                $isFieldOfficer = $fieldOfficerIds->has($employee->id);
                yield [$employee, $this->buildRows(
                    $start,
                    $end,
                    $punches->get($employee->id, collect()),
                    $business->get($employee->id, collect()),
                    $isFieldOfficer,
                    $includeEvidence,
                ), $isFieldOfficer];
            }
        }
    }

    /**
     * @param  Collection<string, Collection<int, AttendanceRecord>>  $punches
     * @param  Collection<int, OutsideWorkRecord>  $business
     * @return list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>
     */
    private function buildRows(CarbonImmutable $start, CarbonImmutable $end, Collection $punches, Collection $business, bool $isFieldOfficer, bool $includeEvidence): array
    {
        $rows = [];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            $dateKey = $date->toDateString();
            $records = $punches->get($dateKey, collect());
            $fieldOfficerTimes = $isFieldOfficer ? $this->fieldOfficerTimes($records) : null;

            $morning = [];
            $afternoon = [];
            $fullDay = [];
            foreach ($business as $record) {
                if ($date->lt($record->work_date) || $date->gt($record->work_end_date ?? $record->work_date)) {
                    continue;
                }

                $label = preg_match('/^OB\b/i', $record->activity_name) ? $record->activity_name : 'OB '.$record->activity_name;
                if (filled($record->location)) {
                    $label .= ' @ '.$record->location;
                }

                match ($record->officialBusinessPeriod()) {
                    OfficialBusinessPeriod::Morning => $morning[] = $label,
                    OfficialBusinessPeriod::Afternoon => $afternoon[] = $label,
                    OfficialBusinessPeriod::WholeDay => $fullDay[] = $label,
                };
            }

            if ($fullDay === [] && $morning === [] && $afternoon === [] && $records->isEmpty() && $date->isWeekend()) {
                $fullDay[] = strtoupper($date->format('l'));
            }

            $rows[] = [
                'date' => $dateKey,
                'day' => $date->day,
                ...($includeEvidence && $records->isNotEmpty() ? ['evidence' => $records->map(fn (AttendanceRecord $record) => [
                    'id' => $record->id, 'transaction' => $record->transaction_number,
                    'type' => $record->type->label(), 'source' => $record->source->value,
                    'recorded' => $record->recorded_at->toIso8601String(), 'effective' => $record->effective_at->toIso8601String(),
                    'workplace' => $record->workplace->name, 'distance' => $record->distance_meters,
                    'photo' => $record->photo?->isCapture() ? $record->photo->locationLabel() : null,
                ])->values()->all()] : []),
                'punches' => $fieldOfficerTimes ?? $this->actualTimes($records, $date->isBefore(today())),
                'morning' => $morning === [] ? null : implode(' / ', $morning),
                'afternoon' => $afternoon === [] ? null : implode(' / ', $afternoon),
                'fullDay' => $fullDay === [] ? null : implode(' / ', $fullDay),
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     * @return list<string>|null
     */
    private function fieldOfficerTimes(Collection $records): ?array
    {
        $arrival = $records->first();
        $departure = $records->last();
        if ($records->count() !== 2
            || $arrival?->type !== AttendanceType::TimeIn
            || $departure?->type !== AttendanceType::TimeOut
            || $departure->paired_time_in_id !== $arrival->id
            || $arrival->effective_at->hour >= 12
            || $departure->effective_at->hour < 12) {
            return null;
        }

        $workedAfternoon = $departure->effective_at->hour >= 13;

        return [
            $arrival->effective_at->format('g:i A'),
            '12:00 PM',
            $workedAfternoon ? '1:00 PM' : '',
            $workedAfternoon ? $departure->effective_at->format('g:i A') : '',
        ];
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     * @return list<string>
     */
    private function actualTimes(Collection $records, bool $pastDay): array
    {
        $times = ['', '', '', ''];
        $pairedIds = $records->pluck('paired_time_in_id')->filter()->flip();
        $timeIns = $records->where('type', AttendanceType::TimeIn);

        foreach ($records as $record) {
            $morning = $record->effective_at->hour < 12;
            if ($record->type === AttendanceType::TimeIn) {
                if ($pastDay && ! $pairedIds->has($record->id)) {
                    continue;
                }

                $slot = $morning ? 0 : 2;
                if ($times[$slot] === '') {
                    $times[$slot] = $record->effective_at->format('g:i A');
                }

                continue;
            }

            $arrival = $timeIns->firstWhere('id', $record->paired_time_in_id);
            $nextArrival = $timeIns->first(fn (AttendanceRecord $punch) => $punch->effective_at > $record->effective_at);
            $isLunch = $arrival !== null && $arrival->effective_at->hour < 12 && $nextArrival !== null;
            $slot = $morning || $isLunch ? 1 : 3;
            $times[$slot] = $record->effective_at->format('g:i A');
        }

        return $times;
    }

    /**
     * @param  iterable<Employee>  $employees
     * @return Generator<int, list<string>>
     */
    public function consolidatedCsv(iterable $employees, CarbonImmutable $start, CarbonImmutable $end, ?int $workplaceId): Generator
    {
        yield ['Employee code', 'Employee name', 'Workplace', 'Date', 'AM arrival', 'AM departure', 'PM arrival', 'PM departure', 'AM Official Business', 'PM Official Business', 'Full-day Official Business or weekend', 'Undertime hours', 'Undertime minutes'];

        foreach ($this->employeeRows($employees, $start, $end, $workplaceId) as [$employee, $rows]) {
            $code = $this->csvText($employee->employee_code);
            $name = $this->csvText($employee->full_name);
            $workplace = $this->csvText($employee->defaultWorkplace->name ?? '');

            foreach ($rows as $row) {
                [$amIn, $amOut, $pmIn, $pmOut] = $row['punches'];
                $morning = $row['fullDay'] === null && $row['morning'] === null;
                $afternoon = $row['fullDay'] === null && $row['afternoon'] === null;
                yield [
                    $code, $name, $workplace, $row['date'],
                    $morning ? $amIn : '', $morning ? $amOut : '', $afternoon ? $pmIn : '', $afternoon ? $pmOut : '',
                    $row['morning'] ?? '', $row['afternoon'] ?? '', $row['fullDay'] ?? '', '', '',
                ];
            }
        }
    }

    public function printResponse(Request $request, Employee $employee, CarbonImmutable $start, CarbonImmutable $end, ?int $workplaceId = null): Response
    {
        $period = $this->periodLabel($start, $end);
        $crossesMonth = ! $start->isSameMonth($end);
        $sheet = new Form48Sheet($employee->full_name, $period, $this->rows($employee, $start, $end, $workplaceId), $crossesMonth);
        $response = Inertia::render('Form48Print', [
            'name' => $employee->full_name,
            'period' => $period,
            'crossesMonth' => $crossesMonth,
            'rows' => $sheet->printRows(),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function csvText(string $text): string
    {
        return preg_match('/^[\s\p{Z}]*[=+\-@]|^[\t\r\n]/u', $text) ? "'".$text : $text;
    }

    /** @param iterable<list<int|string>> $records */
    public function downloadCsv(iterable $records, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($records): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new RuntimeException('Could not open the DTR CSV stream.');
            }

            try {
                fwrite($output, "\xEF\xBB\xBF");
                foreach ($records as $row) {
                    fputcsv($output, $row, escape: '', eol: "\r\n");
                }
            } finally {
                fclose($output);
            }
        }, $filename, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function periodLabel(CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($start->isSameMonth($end)) {
            return $start->format('F j').'-'.$end->format('j, Y');
        }

        return $start->format('F j, Y').' - '.$end->format('F j, Y');
    }

    /**
     * @param  list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>  $rows
     * @return Generator<int, list<int|string>>
     */
    public function csv(string $name, string $period, array $rows): Generator
    {
        $name = $this->csvText($name);

        yield ['Civil Service Form No. 48'];
        yield ['DAILY TIME RECORD'];
        yield [];
        yield [$name];
        yield ['(Name)'];
        yield [];
        yield ['For the month of', '', $period];
        yield ['Official hours for arrival and departure', '', 'Regular days'];
        yield ['', '', 'Saturdays'];
        yield [];
        yield ['Day', 'A.M.', '', 'P.M.', '', 'UNDERTIME', ''];
        yield ['', 'Arrival', 'Departure', 'Arrival', 'Departure', 'Hours', 'Minutes'];

        foreach ($rows as $row) {
            [$amIn, $amOut, $pmIn, $pmOut] = $row['punches'];
            yield $row['fullDay'] !== null
                ? [$row['day'], $row['fullDay'], '', '', '', '', '']
                : [$row['day'], $row['morning'] ?? $amIn, $row['morning'] === null ? $amOut : '', $row['afternoon'] ?? $pmIn, $row['afternoon'] === null ? $pmOut : '', '', ''];
        }

        yield ['TOTAL', '', '', '', '', '', ''];
        yield [];
        yield [self::CERTIFICATION];
        yield [];
        yield [$name];
        yield [];
        yield ['VERIFIED as to the prescribed office hours:'];
        yield [];
        yield ['In Charge'];
    }
}
