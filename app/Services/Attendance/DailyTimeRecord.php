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

class DailyTimeRecord
{
    public const CERTIFICATION = 'I certify on my honor that the above is a true and correct report of the hours of work performed, record of which was made daily at the time of arrival and departure from office.';

    /**
     * @return list<array{day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>
     */
    public function rows(Employee $employee, CarbonImmutable $start, CarbonImmutable $end, ?int $workplaceId = null): array
    {
        $punches = $employee->attendanceRecords()->notVoided()
            ->when($workplaceId !== null, fn ($query) => $query->where('workplace_id', $workplaceId))
            ->where('effective_at', '>=', $start)
            ->where('effective_at', '<', $end->addDay())
            ->orderBy('effective_at')->orderBy('id')->get()
            ->groupBy(fn (AttendanceRecord $record) => $record->effective_at->toDateString());

        $business = $employee->outsideWorkRecords()
            ->where('status', RequestStatus::Approved)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('id')->get()
            ->groupBy(fn (OutsideWorkRecord $record) => $record->work_date->toDateString());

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
                'day' => $date->day,
                'punches' => $times,
                'morning' => $morning === [] ? null : implode(' / ', $morning),
                'afternoon' => $afternoon === [] ? null : implode(' / ', $afternoon),
                'fullDay' => $fullDay === [] ? null : implode(' / ', $fullDay),
            ];
        }

        return $rows;
    }

    public function periodLabel(CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($start->isSameMonth($end)) {
            return $start->format('F j').'-'.$end->format('j, Y');
        }

        return $start->format('F j, Y').' - '.$end->format('F j, Y');
    }

    /**
     * @param  list<array{day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>  $rows
     * @return Generator<int, list<int|string>>
     */
    public function csv(string $name, string $period, array $rows): Generator
    {
        $name = preg_match('/^[\s\p{Z}]*[=+\-@]|^[\t\r\n]/u', $name) ? "'".$name : $name;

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
