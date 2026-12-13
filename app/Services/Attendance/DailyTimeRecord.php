<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceType;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use RuntimeException;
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
     * @return Generator<int, array{Employee, list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>}>
     */
    public function employeeRows(iterable $employees, CarbonImmutable $start, CarbonImmutable $end, ?int $workplaceId = null): Generator
    {
        $employees = LazyCollection::make(function () use ($employees): Generator {
            foreach ($employees as $employee) {
                yield $employee;
            }
        });

        foreach ($employees->chunk(100) as $batch) {
            $ids = $batch->map(fn (Employee $employee) => $employee->id)->values()->all();
            $punches = AttendanceRecord::query()->whereIn('employee_id', $ids)->notVoided()
                ->when($workplaceId !== null, fn ($query) => $query->where('workplace_id', $workplaceId))
                ->where('effective_at', '>=', $start)->where('effective_at', '<', $end->addDay())
                ->orderBy('effective_at')->orderBy('id')->get()
                ->groupBy(['employee_id', fn (AttendanceRecord $record) => $record->effective_at->toDateString()]);
            $business = OutsideWorkRecord::query()->whereIn('employee_id', $ids)
                ->where('status', RequestStatus::Approved)
                ->where('work_date', '>=', $start->toDateString())
                ->where('work_date', '<', $end->addDay()->toDateString())
                ->orderBy('id')->get()
                ->groupBy(['employee_id', fn (OutsideWorkRecord $record) => $record->work_date->toDateString()]);

            foreach ($batch as $employee) {
                yield [$employee, $this->buildRows($start, $end, $punches->get($employee->id, collect()), $business->get($employee->id, collect()))];
            }
        }
    }

    /**
     * @param  Collection<string, Collection<int, AttendanceRecord>>  $punches
     * @param  Collection<string, Collection<int, OutsideWorkRecord>>  $business
     * @return list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>
     */
    private function buildRows(CarbonImmutable $start, CarbonImmutable $end, Collection $punches, Collection $business): array
    {
        $rows = [];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            $dateKey = $date->toDateString();
            $times = ['', '', '', ''];
            $records = $punches->get($dateKey, collect());
            $timeIns = $records->where('type', AttendanceType::TimeIn);

            foreach ($records as $record) {
                $time = $record->effective_at->format('H:i');
                if ($record->type === AttendanceType::TimeIn) {
                    $slot = $time < '12:00' ? 0 : 2;
                    if ($times[$slot] === '') {
                        $times[$slot] = $record->effective_at->format('g:i A');
                    }

                    continue;
                }

                $arrival = $timeIns->firstWhere('id', $record->paired_time_in_id);
                $nextArrival = $timeIns->first(fn (AttendanceRecord $punch) => $punch->effective_at > $record->effective_at);
                $isLunch = $arrival !== null
                    && $arrival->effective_at->hour < 12
                    && $nextArrival !== null;
                $slot = $time < '12:00' || $isLunch ? 1 : 3;
                $times[$slot] = $record->effective_at->format('g:i A');
            }

            $morning = [];
            $afternoon = [];
            $fullDay = [];
            foreach ($business->get($dateKey, []) as $record) {
                $label = 'OB '.$record->activity_name.' @ '.$record->location;
                match ($record->officialBusinessPeriod()) {
                    OfficialBusinessPeriod::Morning => $morning[] = $label,
                    OfficialBusinessPeriod::Afternoon => $afternoon[] = $label,
                    OfficialBusinessPeriod::WholeDay => $fullDay[] = $label,
                };
            }

            if ($morning === [] && $afternoon === [] && $fullDay === [] && $records->count() === 2
                && $records->first()?->type === AttendanceType::TimeIn && $records->last()?->type === AttendanceType::TimeOut) {
                $times = [
                    $records->first()->effective_at->format('g:i A'),
                    '',
                    '',
                    $records->last()->effective_at->format('g:i A'),
                ];
            }

            if ($fullDay === [] && $morning === [] && $afternoon === [] && $records->isEmpty() && $date->isWeekend()) {
                $fullDay[] = strtoupper($date->format('l'));
            }

            $rows[] = [
                'date' => $dateKey,
                'day' => $date->day,
                'punches' => $times,
                'morning' => $morning === [] ? null : implode(' / ', $morning),
                'afternoon' => $afternoon === [] ? null : implode(' / ', $afternoon),
                'fullDay' => $fullDay === [] ? null : implode(' / ', $fullDay),
            ];
        }

        return $rows;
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
