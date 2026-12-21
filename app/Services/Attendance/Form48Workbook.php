<?php

namespace App\Services\Attendance;

use App\Models\Employee;
use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;
use ZipArchive;

class Form48Workbook
{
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
                $sheet = new Form48Sheet($employee->full_name, $report->periodLabel($start, $end), $rows, ! $start->isSameMonth($end));
                $this->add($zip, "xl/worksheets/sheet{$index}.xml", $sheet->xml());
            }
            if ($sheets === []) {
                $sheets[] = 'Daily Time Record';
                $sheet = new Form48Sheet('No employees match these filters', $report->periodLabel($start, $end), [], false);
                $this->add($zip, 'xl/worksheets/sheet1.xml', $sheet->xml());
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
        $printAreas = '';

        foreach ($sheets as $offset => $name) {
            $index = $offset + 1;
            $name = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheetList .= '<sheet name="'.$name.'" sheetId="'.$index.'" r:id="rId'.$index.'"/>';
            $printAreas .= '<definedName name="_xlnm.Print_Area" localSheetId="'.$offset.'">&apos;'.$name.'&apos;!$A$1:$P$58</definedName>';
            $relationships .= '<Relationship Id="rId'.$index.'" Type="'.self::OFFICE_REL.'/worksheet" Target="worksheets/sheet'.$index.'.xml"/>';
            $parts .= '<Override PartName="/xl/worksheets/sheet'.$index.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $this->add($zip, '[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'.$parts.'</Types>');
        $this->add($zip, '_rels/.rels', '<Relationships xmlns="'.self::PACKAGE_REL.'"><Relationship Id="workbook" Type="'.self::OFFICE_REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $this->add($zip, 'xl/_rels/workbook.xml.rels', '<Relationships xmlns="'.self::PACKAGE_REL.'">'.$relationships.'</Relationships>');
        $this->add($zip, 'xl/workbook.xml', '<workbook xmlns="'.self::SHEET_NS.'" xmlns:r="'.self::OFFICE_REL.'"><sheets>'.$sheetList.'</sheets><definedNames>'.$printAreas.'</definedNames></workbook>');
        $this->add($zip, 'xl/styles.xml', Form48Sheet::styles());
    }
}
