<?php

namespace App\Services\Attendance;

use App\Models\Employee;
use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;
use ZipArchive;

class Form48Workbook
{
    private const COLUMNS = 'ABCDEFGHIJKLMNOP';

    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const OFFICE_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** @param iterable<Employee> $employees */
    public function create(iterable $employees, DailyTimeRecord $report, CarbonImmutable $start, CarbonImmutable $end, ?int $workplaceId): string
    {
        $path = tempnam(sys_get_temp_dir(), 'dtr-');
        if ($path === false) {
            throw new RuntimeException('Could not allocate the DTR workbook.');
        }

        $zip = new ZipArchive;
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open the DTR workbook.');
            }

            $sheets = [];
            foreach ($report->employeeRows($employees, $start, $end, $workplaceId) as [$employee, $rows]) {
                $index = count($sheets) + 1;
                $sheets[] = 'DTR '.$index.' '.mb_substr(preg_replace('/[^\pL\pN_-]/u', '', $employee->employee_code) ?? '', 0, 18);
                $this->add($zip, "xl/worksheets/sheet{$index}.xml", $this->sheet($employee->full_name, $report->periodLabel($start, $end), $rows, ! $start->isSameMonth($end)));
            }
            if ($sheets === []) {
                $sheets[] = 'Daily Time Record';
                $this->add($zip, 'xl/worksheets/sheet1.xml', $this->sheet('No employees match these filters', $report->periodLabel($start, $end), [], false));
            }

            $this->addWorkbookParts($zip, $sheets);
            if (! $zip->close()) {
                throw new RuntimeException('Could not write the DTR workbook.');
            }
        } catch (Throwable $exception) {
            if ($zip->filename !== '') {
                $zip->close();
            }
            unlink($path);
            throw $exception;
        }

        return $path;
    }

    private function add(ZipArchive $zip, string $name, string $content): void
    {
        if (! $zip->addFromString($name, self::XML.$content)) {
            throw new RuntimeException('Could not add a part to the DTR workbook.');
        }
    }

    /** @param list<string> $sheets */
    private function addWorkbookParts(ZipArchive $zip, array $sheets): void
    {
        $parts = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $relationships = '<Relationship Id="styles" Type="'.self::OFFICE_REL.'/styles" Target="styles.xml"/>';
        $sheetList = '';

        foreach ($sheets as $offset => $name) {
            $index = $offset + 1;
            $sheetList .= '<sheet name="'.$this->xml($name).'" sheetId="'.$index.'" r:id="rId'.$index.'"/>';
            $relationships .= '<Relationship Id="rId'.$index.'" Type="'.self::OFFICE_REL.'/worksheet" Target="worksheets/sheet'.$index.'.xml"/>';
            $parts .= '<Override PartName="/xl/worksheets/sheet'.$index.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $this->add($zip, '[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'.$parts.'</Types>');
        $this->add($zip, '_rels/.rels', '<Relationships xmlns="'.self::PACKAGE_REL.'"><Relationship Id="workbook" Type="'.self::OFFICE_REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $this->add($zip, 'xl/_rels/workbook.xml.rels', '<Relationships xmlns="'.self::PACKAGE_REL.'">'.$relationships.'</Relationships>');
        $this->add($zip, 'xl/workbook.xml', '<workbook xmlns="'.self::SHEET_NS.'" xmlns:r="'.self::OFFICE_REL.'"><sheets>'.$sheetList.'</sheets></workbook>');
        $this->add($zip, 'xl/styles.xml', $this->styles());
    }

    /**
     * Each definition contains the cell text and its span across the seven Form 48 columns.
     *
     * @param  list<array{date: string, day: int, punches: list<string>, morning: ?string, afternoon: ?string, fullDay: ?string}>  $rows
     */
    private function sheet(string $name, string $period, array $rows, bool $crossesMonth): string
    {
        $form = [
            [['Civil Service Form No. 48', 7]],
            [['DAILY TIME RECORD', 7, 1]],
            [[$name, 7, 1]],
            [['For the period '.$period, 7]],
            [['Official hours for arrival and departure', 7]],
            [['Regular days: _____________________', 7]],
            [['Saturdays: ________________________', 7]],
            [['Day', 1, 1], ['A.M.', 2, 1], ['P.M.', 2, 1], ['UNDERTIME', 2, 1]],
            [['', 1, 1], ['Arrival', 1, 1], ['Departure', 1, 1], ['Arrival', 1, 1], ['Departure', 1, 1], ['Hours', 1, 1], ['Minutes', 1, 1]],
        ];

        foreach ($rows as $row) {
            $day = $crossesMonth ? substr($row['date'], 5) : (string) $row['day'];
            [$amIn, $amOut, $pmIn, $pmOut] = $row['punches'];
            $morning = $row['morning'] === null ? [[$amIn, 1], [$amOut, 1]] : [[$row['morning'], 2]];
            $afternoon = $row['afternoon'] === null ? [[$pmIn, 1], [$pmOut, 1]] : [[$row['afternoon'], 2]];
            $punches = $row['fullDay'] === null ? [...$morning, ...$afternoon] : [[$row['fullDay'], 4]];
            $form[] = [[$day, 1], ...$punches, ['', 1], ['', 1]];
        }

        $form[] = [['TOTAL', 5, 1], ['', 1, 1], ['', 1, 1]];
        $form[] = [[DailyTimeRecord::CERTIFICATION, 7]];
        $form[] = [['', 7]];
        $form[] = [['Employee signature over printed name', 7]];
        $form[] = [['VERIFIED as to the prescribed office hours', 7]];
        $form[] = [['', 7]];
        $form[] = [['In Charge signature over printed name', 7]];

        $cells = '';
        $merges = '';
        foreach ($form as $offset => $entries) {
            $rowNumber = $offset + 1;
            $maxLines = 1;
            foreach ($entries as [$value, $span]) {
                $maxLines = max($maxLines, (int) ceil(mb_strlen($value) / ($span * 11)));
            }

            $height = min(105, max(15, 14 * $maxLines + 3));
            $cells .= '<row r="'.$rowNumber.'" ht="'.$height.'" customHeight="1">';
            foreach ([0, 9] as $firstColumn) {
                $column = $firstColumn;
                foreach ($entries as $entry) {
                    [$value, $span] = $entry;
                    $style = $entry[2] ?? 0;
                    $from = self::COLUMNS[$column].$rowNumber;
                    $to = self::COLUMNS[$column + $span - 1].$rowNumber;
                    for ($i = 0; $i < $span; $i++) {
                        $cell = self::COLUMNS[$column + $i].$rowNumber;
                        $cells .= '<c r="'.$cell.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$this->xml($i === 0 ? $value : '').'</t></is></c>';
                    }
                    if ($span > 1) {
                        $merges .= '<mergeCell ref="'.$from.':'.$to.'"/>';
                    }
                    $column += $span;
                }
            }
            $cells .= '</row>';
        }

        return '<worksheet xmlns="'.self::SHEET_NS.'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<cols><col min="1" max="7" width="12" customWidth="1"/><col min="8" max="9" width="3" customWidth="1"/><col min="10" max="16" width="12" customWidth="1"/></cols>'
            .'<sheetData>'.$cells.'</sheetData><mergeCells>'.$merges.'</mergeCells>'
            .'<pageMargins left="0.25" right="0.25" top="0.3" bottom="0.3" header="0" footer="0"/>'
            .'<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="1"/></worksheet>';
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }

    private function styles(): string
    {
        return '<styleSheet xmlns="'.self::SHEET_NS.'">'
            .'<fonts count="2"><font><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="10"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}
