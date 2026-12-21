<?php

namespace App\Services\Attendance;

use DateTimeImmutable;
use UnexpectedValueException;

class Form48Sheet
{
    private const COLUMNS = 'ABCDEFGHIJKLMNOP';

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** @var array<string, array{int, int, string, int}> Font, border, alignment, number format. */
    private const STYLES = [
        'normal' => [7, 0, 'center', 0],
        'caption' => [1, 0, 'left', 0],
        'title' => [2, 0, 'center', 0],
        'name' => [3, 1, 'center', 0],
        'hours' => [4, 0, 'center', 0],
        'line' => [7, 1, 'center', 0],
        'heading' => [5, 2, 'center', 0],
        'time' => [6, 2, 'center', 20],
        'activity' => [6, 2, 'center', 0],
        'blank' => [0, 2, 'center', 0],
        'total' => [5, 2, 'right', 0],
        'certification' => [1, 0, 'center', 0],
        'signature' => [0, 1, 'center', 0],
        'verifier' => [3, 0, 'center', 0],
        'divider' => [0, 3, 'center', 0],
    ];

    /** @var array<int, array<int, array{value: string|int, style: string, width: int, height: int}>> */
    private array $cells = [];

    /** @var array<int, float> */
    private array $heights = [
        2 => 18.5, 4 => 8.25, 5 => 24, 8 => 16.5, 9 => 16, 10 => 16,
        48 => 19.5, 49 => 33, 51 => 29.25, 56 => 16.5, 58 => 12.75,
    ];

    /**
     * @param  list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>  $rows
     */
    public function __construct(string $name, string $period, array $rows, private readonly bool $crossesMonth)
    {
        $this->cell(1, 0, 'Civil Service Form No. 48', 'caption', 7);
        $this->cell(2, 0, 'DAILY TIME RECORD', 'title', 7);
        $this->cell(3, 0, '-----o0o-----', 'normal', 7);
        $this->cell(5, 0, $name, 'name', 7);
        $this->cell(6, 0, ' (Name)', 'normal', 7);
        $this->cell(8, 0, 'For the month of', 'caption', 2);
        $this->cell(8, 2, $period, 'name', 5);
        $this->cell(9, 0, 'Official hours for arrival and departure', 'hours', 2, 2);
        $this->cell(9, 2, 'Regular days', 'certification', 2);
        $this->cell(10, 2, 'Saturdays', 'certification', 2);
        $this->cell(9, 4, '', 'line', 3);
        $this->cell(10, 4, '', 'line', 3);

        $this->cell(13, 0, 'Day', 'heading', 1, 2);
        $this->cell(13, 1, 'A.M.', 'heading', 2);
        $this->cell(13, 3, 'P.M.', 'heading', 2);
        $this->cell(13, 5, 'UNDERTIME', 'heading', 2);
        foreach (['Arrival', 'Departure', 'Arrival', 'Departure', 'Hours', 'Minutes'] as $index => $label) {
            $this->cell(14, $index + 1, $label, 'heading');
        }

        $this->days($rows);
        $this->cell(46, 0, 'TOTAL', 'total', 5);
        $this->cell(46, 5, '', 'blank');
        $this->cell(46, 6, '', 'blank');
        $this->cell(48, 0, DailyTimeRecord::CERTIFICATION, 'certification', 7, 2);
        $this->cell(51, 0, $name, 'signature', 7);
        $this->cell(53, 0, 'VERIFIED as to the prescribed office hours:', 'caption', 7);
        $this->cell(56, 0, config()->string('dtr.form_48.in_charge'), 'verifier', 7);
        $this->cell(57, 0, config()->string('dtr.form_48.position'), 'line', 7);
        $this->cell(58, 0, 'In Charge', 'certification', 7);
    }

    /**
     * @param  list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>  $rows
     */
    private function days(array $rows): void
    {
        $days = $this->crossesMonth ? $rows : array_column($rows, null, 'day');
        $holidays = config()->array('dtr.form_48.holidays');
        $mergedUntil = 0;

        for ($day = 1; $day <= 31; $day++) {
            $number = 14 + $day;
            $index = $this->crossesMonth ? $day - 1 : $day;
            $row = $days[$index] ?? null;
            $label = $this->crossesMonth ? ($row ? substr($row['date'], 5) : '') : $day;
            $this->cell($number, 0, $label, 'heading');
            $this->cell($number, 5, '', 'blank');
            $this->cell($number, 6, '', 'blank');

            if ($day <= $mergedUntil) {
                continue;
            }

            $fullDay = $row['fullDay'] ?? null;
            if ($row && ! $fullDay && ! $row['morning'] && ! $row['afternoon'] && ! array_filter($row['punches'])) {
                $fullDay = $holidays[$row['date']] ?? null;
            }

            if ($fullDay !== null) {
                $span = 1;
                while (str_starts_with($fullDay, 'OB ') && ($days[$index + $span]['fullDay'] ?? null) === $fullDay) {
                    $span++;
                }
                $mergedUntil = $day + $span - 1;
                $this->activity($number, 1, $fullDay, 4, $span);

                continue;
            }

            foreach ([1 => 'morning', 3 => 'afternoon'] as $column => $half) {
                if (isset($row[$half])) {
                    $this->activity($number, $column, $row[$half], 2, 1);
                } else {
                    $this->cell($number, $column, $row['punches'][$column - 1] ?? '', 'time');
                    $this->cell($number, $column + 1, $row['punches'][$column] ?? '', 'time');
                }
            }
        }
    }

    private function activity(int $number, int $column, string $label, int $width, int $span): void
    {
        $this->cell($number, $column, $label, 'activity', $width, $span);
        $lines = substr_count(wordwrap($label, $width * 8, "\n", true), "\n") + 1;
        $height = min(409, ceil(($lines * 16 + 4) / $span));
        for ($offset = 0; $offset < $span; $offset++) {
            $row = $number + $offset;
            $this->heights[$row] = max($this->heights[$row] ?? 19.5, $height);
        }
    }

    private function cell(int $row, int $column, string|int $value, string $style, int $width = 1, int $height = 1): void
    {
        $this->cells[$row][$column] = compact('value', 'style', 'width', 'height');
    }

    private function rowHeight(int $row): float
    {
        return $this->heights[$row] ?? ($row >= 13 && $row <= 46 ? 19.5 : 14.5);
    }

    /** @return list<array{height: float, cells: list<array{value: string|int, style: string, width: int, height: int}>}> */
    public function printRows(): array
    {
        $rows = [];
        for ($row = 1; $row <= 58; $row++) {
            $cells = $this->cells[$row] ?? [];
            ksort($cells);
            $rows[] = ['height' => $this->rowHeight($row), 'cells' => array_values($cells)];
        }

        return $rows;
    }

    /** @return array{array<int, array<int, array{string|int, string}>>, list<string>} */
    private function workbookCells(): array
    {
        $cells = $merges = [];
        foreach ($this->cells as $row => $columns) {
            foreach ($columns as $column => $cell) {
                foreach ([$column, $column + 9] as $left) {
                    $right = $left + $cell['width'] - 1;
                    $bottom = $row + $cell['height'] - 1;
                    if ($right > $left || $bottom > $row) {
                        $merges[] = self::COLUMNS[$left].$row.':'.self::COLUMNS[$right].$bottom;
                    }
                    for ($y = $row; $y <= $bottom; $y++) {
                        for ($x = $left; $x <= $right; $x++) {
                            $cells[$y][$x] = [$y === $row && $x === $left ? $cell['value'] : '', $cell['style']];
                        }
                    }
                }
            }
        }

        return [$cells, $merges];
    }

    public function xml(): string
    {
        $dayWidth = $this->crossesMonth ? 7 : 3.75;
        $columns = '';
        foreach ([0, 9] as $offset) {
            $columns .= '<col min="'.($offset + 1).'" max="'.($offset + 1).'" width="'.$dayWidth.'" customWidth="1"/>'
                .'<col min="'.($offset + 2).'" max="'.($offset + 4).'" width="9.375" customWidth="1"/>'
                .'<col min="'.($offset + 5).'" max="'.($offset + 5).'" width="12.5" customWidth="1"/>'
                .'<col min="'.($offset + 6).'" max="'.($offset + 7).'" width="9.375" customWidth="1"/>';
            if ($offset === 0) {
                $columns .= '<col min="8" max="9" width="3.25" customWidth="1"/>';
            }
        }

        [$workbookCells, $ranges] = $this->workbookCells();
        $data = '';
        $styleIds = array_flip(array_keys(self::STYLES));
        for ($row = 1; $row <= 58; $row++) {
            $height = $this->rowHeight($row);
            $data .= '<row r="'.$row.'" ht="'.$height.'" customHeight="1">';
            $cells = $workbookCells[$row] ?? [];
            $cells[7] = ['', 'divider'];
            ksort($cells);
            foreach ($cells as $column => [$value, $style]) {
                $address = self::COLUMNS[$column].$row;
                $data .= '<c r="'.$address.'" s="'.$styleIds[$style].'"';
                if (($column >= 14 && $row >= 15 && $row <= 46) || ($column === 9 && in_array($row, [56, 57], true))) {
                    $source = self::COLUMNS[$column - 9].$row;
                    $data .= ' t="str"><f>IF('.$source.'="","",'.$source.')</f><v>'.$this->escape((string) $value).'</v></c>';
                } elseif ($value === '') {
                    $data .= '/>';
                } elseif (is_int($value)) {
                    $data .= '><v>'.$value.'</v></c>';
                } elseif ($style === 'time') {
                    $data .= '>'.$this->timeValue($value).'</c>';
                } else {
                    $data .= ' t="inlineStr"><is><t xml:space="preserve">'.$this->escape($value).'</t></is></c>';
                }
            }
            $data .= '</row>';
        }

        $merges = '';
        foreach ($ranges as $range) {
            $merges .= '<mergeCell ref="'.$range.'"/>';
        }

        return '<worksheet xmlns="'.self::NS.'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<dimension ref="A1:P58"/><sheetViews><sheetView showGridLines="0" workbookViewId="0"/></sheetViews>'
            .'<cols>'.$columns.'</cols><sheetData>'.$data.'</sheetData><mergeCells>'.$merges.'</mergeCells>'
            .'<printOptions horizontalCentered="1"/>'
            .'<pageMargins left="0.25" right="0.25" top="0.25" bottom="0.25" header="0" footer="0"/>'
            .'<pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="1"/></worksheet>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }

    /**
     * The printed form uses a 12-hour clock without suffixes. Keep the 24-hour
     * punch in the formula and cache the same numeric clock value as Form 48.
     */
    private function timeValue(string $punch): string
    {
        $time = DateTimeImmutable::createFromFormat('!g:i A', $punch);
        if ($time === false) {
            throw new UnexpectedValueException('Invalid time in daily time record.');
        }

        $hour = (int) $time->format('G');
        $minute = (int) $time->format('i');
        $clockHour = $hour > 12 ? $hour - 12 : $hour;
        $formula = $hour > 12 ? '<f>TIME('.$hour.','.$minute.',0)-0.5</f>' : '';

        return $formula.'<v>'.(($clockHour * 60 + $minute) / 1440).'</v>';
    }

    public static function styles(): string
    {
        $fonts = '';
        foreach ([11, 9, 14, 12, 8, 10, 11, 9] as $id => $size) {
            $emphasis = match ($id) {
                1, 4 => '<i/>',
                2, 3, 5, 6 => '<b/>',
                default => '',
            };
            $fonts .= '<font>'.$emphasis.'<sz val="'.$size.'"/><name val="Calibri"/></font>';
        }

        $formats = '';
        foreach (self::STYLES as $style => [$font, $border, $alignment, $format]) {
            $vertical = in_array($style, ['name', 'signature'], true) ? 'bottom' : 'center';
            $fit = in_array($style, ['activity', 'hours', 'certification'], true) ? 'wrapText="1"' : 'shrinkToFit="1"';
            $formats .= '<xf numFmtId="'.$format.'" fontId="'.$font.'" fillId="0" borderId="'.$border.'" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1">'
                .'<alignment horizontal="'.$alignment.'" vertical="'.$vertical.'" '.$fit.'/></xf>';
        }

        return '<styleSheet xmlns="'.self::NS.'">'
            .'<fonts count="8">'.$fonts.'</fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="4"><border/><border><bottom style="thin"/></border>'
            .'<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border>'
            .'<border><right style="thin"/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.count(self::STYLES).'">'.$formats.'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}
