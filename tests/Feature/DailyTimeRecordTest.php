<?php

use App\Enums\AttendanceType;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array<string, string> */
function form48Parts(TestResponse $response): array
{
    $file = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($file))->toBeTrue();
    try {
        $parts = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $parts[$zip->getNameIndex($index)] = $zip->getFromIndex($index);
        }

        return $parts;
    } finally {
        $zip->close();
        unlink($file);
    }
}

/** @return array<string, SimpleXMLElement> */
function form48Cells(string $xml): array
{
    $cells = [];
    foreach (simplexml_load_string($xml)->sheetData->row as $row) {
        foreach ($row->c as $cell) {
            $cells[(string) $cell['r']] = $cell;
        }
    }

    return $cells;
}

test('HR prints two matching portrait A4 copies of a partial month with approved multi-day business', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-16'));
    $employee = employeeAt();
    $employee->update(['full_name' => 'SAMPLE & TEST']);
    config([
        'dtr.form_48.in_charge' => 'OFFICER & REVIEWER',
        'dtr.form_48.position' => 'LGOO VI/Program Manager',
        'dtr.form_48.holidays' => ['2026-11-02' => 'ALL SOULS DAY', '2026-11-04' => 'HOLIDAY C.P.G DAY', '2026-11-05' => 'Office closed'],
    ]);
    foreach ([['08:52', '12:01'], ['12:31', '17:53']] as [$in, $out]) {
        $arrival = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create([
            'effective_at' => '2026-11-05 '.$in,
        ]);
        AttendanceRecord::factory()->timeOutFor($arrival)->create(['effective_at' => '2026-11-05 '.$out]);
    }
    $activity = 'OB @Bohol Tropics CALIBRATION AND DATA ANALYTICS OF THE SEAL OF GOOD LOCAL GOVERNANCE (SGLG) MOCK ASSESSMENT';
    foreach ([
        ['09', '10', $activity],
        ['12', '13', $activity],
        ['16', '16', 'Outside selection'],
    ] as [$from, $to, $label]) {
        OutsideWorkRecord::factory()->for($employee)->create([
            'work_date' => '2026-11-'.$from, 'work_end_date' => '2026-11-'.$to,
            'period' => OfficialBusinessPeriod::WholeDay, 'status' => RequestStatus::Approved,
            'activity_name' => $label, 'location' => '',
        ]);
    }

    $response = $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.daily-time-record.download', [
            'employee_id' => $employee->id, 'date_from' => '2026-11-01', 'date_to' => '2026-11-15', 'format' => 'xlsx',
        ]))->assertDownload('DTR-emp-001-2026-11-01-to-2026-11-15.xlsx');

    $parts = form48Parts($response);
    $workbook = simplexml_load_string($parts['xl/workbook.xml']);
    expect((string) $workbook->definedNames->definedName)->toBe("'DTR 1 EMP-001'!".'$A$1:$P$58');
    $xml = $parts['xl/worksheets/sheet1.xml'];
    $sheet = simplexml_load_string($xml);
    expect((string) $sheet->sheetPr->pageSetUpPr['fitToPage'])->toBe('1')
        ->and((string) $sheet->pageSetup['paperSize'])->toBe('9')
        ->and((string) $sheet->pageSetup['orientation'])->toBe('portrait')
        ->and((string) $sheet->pageSetup['fitToWidth'])->toBe('1')
        ->and((string) $sheet->pageSetup['fitToHeight'])->toBe('1');
    expect($xml)->toContain('B23:E24', 'K23:N24', 'B26:E27', 'K26:N27')
        ->not->toContain('Outside selection', 'Office closed');
    $cells = form48Cells($xml);
    foreach (['A5', 'J5', 'A51', 'J51'] as $address) {
        expect((string) $cells[$address]->is->t)->toBe($employee->full_name);
    }
    foreach (['C8', 'L8'] as $address) {
        expect((string) $cells[$address]->is->t)->toBe('November 1-15, 2026');
    }
    foreach (['B', 'K'] as $column) {
        expect((string) $cells[$column.'15']->is->t)->toBe('SUNDAY')
            ->and((string) $cells[$column.'16']->is->t)->toBe('ALL SOULS DAY')
            ->and((string) $cells[$column.'23']->is->t)->toBe($activity)
            ->and((string) $cells[$column.'29']->is->t)->toBe('SUNDAY')
            ->and((string) $cells[$column.'30']->v)->toBe('');
    }
    foreach (['BCDE', 'KLMN'] as $columns) {
        $minutes = array_map(fn (string $column) => (int) round((float) $cells[$column.'19']->v * 1440), str_split($columns));
        expect($minutes)->toBe([532, 721, 751, 353]);
    }
    expect((string) $cells['J45']->v)->toBe('31')
        ->and((string) $cells['J56']->v)->toBe('OFFICER & REVIEWER')
        ->and((string) $cells['A57']->is->t)->toBe('LGOO VI/Program Manager')
        ->and((string) $cells['P29']->f)->toBe('IF(G29="","",G29)');
});

test('HR workbooks keep cross-month dates and half-day entries on the correct employee sheet', function () {
    $employee = employeeAt();
    $other = employeeAt();
    foreach ([['2026-11-30', OfficialBusinessPeriod::Morning], ['2026-12-01', OfficialBusinessPeriod::Afternoon]] as [$date, $period]) {
        OutsideWorkRecord::factory()->for($other)->create([
            'work_date' => $date, 'period' => $period, 'status' => RequestStatus::Approved,
            'activity_name' => 'Site visit', 'location' => '',
        ]);
    }

    $response = $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.daily-time-record.download', [
            'date_from' => '2026-11-30', 'date_to' => '2026-12-01', 'format' => 'xlsx',
        ]))->assertOk();

    $parts = form48Parts($response);
    $workbook = simplexml_load_string($parts['xl/workbook.xml']);
    expect((string) $workbook->definedNames->definedName[1])->toBe("'DTR 2 EMP-002'!".'$A$1:$P$58');
    expect($parts['xl/worksheets/sheet1.xml'])->not->toContain('OB Site visit');
    expect((string) form48Cells($parts['xl/worksheets/sheet1.xml'])['A5']->is->t)->toBe($employee->full_name);
    $xml = $parts['xl/worksheets/sheet2.xml'];
    expect($xml)->toContain('B15:C15', 'K15:L15', 'D16:E16', 'M16:N16');
    $cells = form48Cells($xml);
    expect((string) $cells['A5']->is->t)->toBe($other->full_name)
        ->and((string) $cells['A15']->is->t)->toBe('11-30')
        ->and((string) $cells['J16']->is->t)->toBe('12-01')
        ->and((string) $cells['K15']->is->t)->toBe('OB Site visit')
        ->and((string) $cells['D16']->is->t)->toBe('OB Site visit');
});

test('HR Form 48 exports apply the default lunch only to a single Field Officer pair', function () {
    $fieldOfficer = employeeAt();
    $fieldOfficer->user->update(['role' => UserRole::FieldOfficer]);
    $coordinator = employeeAt($fieldOfficer->defaultWorkplace);
    $coordinator->user->update(['role' => UserRole::ProgramCoordinator]);

    foreach ([$fieldOfficer, $coordinator] as $employee) {
        $arrival = AttendanceRecord::factory()->for($employee)->for($employee->defaultWorkplace)->create([
            'effective_at' => '2026-11-05 08:15:00',
        ]);
        AttendanceRecord::factory()->timeOutFor($arrival)->create(['effective_at' => '2026-11-05 17:25:00']);
    }

    foreach ([['08:10', '12:10'], ['13:15', '17:20']] as [$timeIn, $timeOut]) {
        $arrival = AttendanceRecord::factory()->for($fieldOfficer)->for($fieldOfficer->defaultWorkplace)->create([
            'effective_at' => '2026-11-06 '.$timeIn,
        ]);
        AttendanceRecord::factory()->timeOutFor($arrival)->create(['effective_at' => '2026-11-06 '.$timeOut]);
    }

    $this->actingAs(User::factory()->humanResources()->create());
    $range = ['date_from' => '2026-11-05', 'date_to' => '2026-11-06'];
    $fieldOfficerFilters = ['employee_id' => $fieldOfficer->id, ...$range];
    $csv = $this->get(route('admin.daily-time-record.download', $fieldOfficerFilters))->assertOk();
    expect($csv->streamedContent())->toContain(
        '5,"8:15 AM","12:00 PM","1:00 PM","5:25 PM",,',
        '6,"8:10 AM","12:10 PM","1:15 PM","5:20 PM",,',
    );
    $coordinatorCsv = $this->get(route('admin.daily-time-record.download', ['employee_id' => $coordinator->id, ...$range]))->assertOk();
    expect($coordinatorCsv->streamedContent())->toContain('5,"8:15 AM",,,"5:25 PM",,');

    $xlsx = $this->get(route('admin.daily-time-record.download', $fieldOfficerFilters + ['format' => 'xlsx']))->assertOk();
    $parts = form48Parts($xlsx);
    $cells = form48Cells($parts['xl/worksheets/sheet1.xml']);
    expect((float) $cells['C19']->v)->toBe(0.5)
        ->and((int) round((float) $cells['D19']->v * 1440))->toBe(60)
        ->and((string) $cells['D19']->f)->toBe('TIME(13,0,0)-0.5');
});

test('office admins can review and download Form 48 data with approved Official Business spans', function () {
    $employee = employeeAt();
    $office = ['workplace_id' => $employee->default_workplace_id, 'employee_id' => $employee->id];
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);

    $arrival = AttendanceRecord::factory()->create([
        ...$office, 'type' => AttendanceType::TimeIn, 'effective_at' => '2026-11-05 08:52:00',
    ]);
    AttendanceRecord::factory()->create([
        ...$office, 'type' => AttendanceType::TimeOut, 'paired_time_in_id' => $arrival->id,
        'effective_at' => '2026-11-05 17:53:00',
    ]);
    foreach ([['08:15', '12:05'], ['13:01', '17:15']] as [$timeIn, $timeOut]) {
        $arrival = AttendanceRecord::factory()->create([
            ...$office, 'type' => AttendanceType::TimeIn, 'effective_at' => '2026-11-10 '.$timeIn,
        ]);
        AttendanceRecord::factory()->create([
            ...$office, 'type' => AttendanceType::TimeOut, 'paired_time_in_id' => $arrival->id,
            'effective_at' => '2026-11-10 '.$timeOut,
        ]);
    }

    foreach ([
        ['2026-11-03', OfficialBusinessPeriod::WholeDay, RequestStatus::Approved, 'Site visit'],
        ['2026-11-05', OfficialBusinessPeriod::Morning, RequestStatus::Endorsed, 'Pending site visit'],
        ['2026-11-06', OfficialBusinessPeriod::Morning, RequestStatus::Approved, 'Training'],
        ['2026-11-09', OfficialBusinessPeriod::Afternoon, RequestStatus::Approved, 'Conference'],
    ] as [$date, $period, $status, $activity]) {
        OutsideWorkRecord::factory()->create([
            'employee_id' => $employee->id, 'work_date' => $date, 'period' => $period,
            'status' => $status, 'activity_name' => $activity, 'location' => 'Provincial office',
        ]);
    }

    $filters = ['employee_id' => $employee->id, 'date_from' => '2026-11-01', 'date_to' => '2026-11-15'];

    $this->actingAs($admin)->get(route('admin.daily-time-record.index', $filters))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/DailyTimeRecord')
            ->where('period', 'November 1-15, 2026')
            ->has('reports.data.0.rows', 15)
            ->where('reports.data.0.rows.0.fullDay', 'SUNDAY')
            ->where('reports.data.0.rows.2.fullDay', 'OB Site visit @ Provincial office')
            ->where('reports.data.0.rows.4.punches', ['8:52 AM', '', '', '5:53 PM'])
            ->where('reports.data.0.rows.5.morning', 'OB Training @ Provincial office')
            ->where('reports.data.0.rows.8.afternoon', 'OB Conference @ Provincial office')
            ->where('reports.data.0.rows.9.punches', ['8:15 AM', '12:05 PM', '1:01 PM', '5:15 PM']));

    $response = $this->get(route('admin.daily-time-record.download', $filters))
        ->assertDownload('DTR-emp-001-2026-11-01-to-2026-11-15.csv');
    expect($response->streamedContent())
        ->toContain('Civil Service Form No. 48', 'Day,A.M.,,P.M.,,UNDERTIME,',
            '3,"OB Site visit @ Provincial office",,,,,',
            '5,"8:52 AM",,,"5:53 PM",,',
            '6,"OB Training @ Provincial office",,,,,',
            '9,,,"OB Conference @ Provincial office",,,')
        ->not->toContain('Pending site visit');
});

test('PD can review and export across workplaces while admins remain scoped to their office', function () {
    $employee = employeeAt();
    $other = employeeAt();
    $admin = User::factory()->admin()->create(['workplace_id' => $other->default_workplace_id]);
    $filters = ['employee_id' => $employee->id, 'date_from' => '2026-11-01', 'date_to' => '2026-11-15'];

    $this->actingAs($admin)->get(route('admin.daily-time-record.index', $filters))->assertNotFound();
    $this->get(route('admin.daily-time-record.download', $filters))->assertNotFound();
    $this->get(route('admin.daily-time-record.download', $filters + ['format' => 'print']))->assertNotFound();

    $pd = User::factory()->create(['role' => UserRole::ProvincialDirector]);
    $this->actingAs($pd)->get(route('admin.daily-time-record.index', $filters))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('period', 'November 1-15, 2026')
            ->where('canReviewAll', true)
            ->where('canDownloadWorkbook', false)
            ->where('reports.data.0.code', $employee->employee_code)
            ->has('reports.data.0.rows', 15));

    $this->get(route('admin.daily-time-record.download', $filters))
        ->assertDownload('DTR-emp-001-2026-11-01-to-2026-11-15.csv');
    $csv = $this->get(route('admin.daily-time-record.download', [
        ...$filters, 'employee_id' => null, 'workplace_id' => $employee->default_workplace_id,
    ]))->assertDownload('DTR-all-2026-11-01-to-2026-11-15.csv');
    expect($csv->streamedContent())->toContain($employee->employee_code)->not->toContain($other->employee_code);
    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.daily-time-record.download', $filters))->assertSuccessful();
});

test('HR defaults to the whole current month and exports scoped data as CSV and Form 48 XLSX', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00'));
    $employee = employeeAt();
    $other = employeeAt();
    $employee->update(['full_name' => '=Employee sample']);
    OutsideWorkRecord::factory()->create([
        'employee_id' => $employee->id, 'work_date' => '2026-12-03', 'period' => OfficialBusinessPeriod::WholeDay,
        'status' => RequestStatus::Approved, 'activity_name' => 'Office visit', 'location' => 'City Hall',
    ]);
    $this->actingAs(User::factory()->humanResources()->create())->get(route('admin.daily-time-record.index'))
        ->assertInertia(fn (Assert $page) => $page->where('filters.employee_id', null)
            ->where('filters.date_from', '2026-12-01')->where('filters.date_to', '2026-12-31')
            ->where('reports.total', 2)->has('reports.data.0.rows', 31));

    $filters = ['workplace_id' => $employee->default_workplace_id, 'date_from' => '2026-12-01', 'date_to' => '2026-12-15'];
    $this->get(route('admin.daily-time-record.download', $filters + ['format' => 'print']))
        ->assertSessionHasErrors('employee_id');
    $this->get(route('admin.daily-time-record.download', $filters + ['format' => 'print', 'employee_id' => $employee->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Form48Print')
        ->where('name', $employee->full_name)
        ->where('period', 'December 1-15, 2026')
        ->where('crossesMonth', false)
        ->has('rows', 58)
        ->where('rows.16.cells.1.value', 'OB Office visit @ City Hall')
        ->where('rows.16.cells.1.width', 4)
        ->where('rows.50.cells.0.value', $employee->full_name));
    $csv = $this->get(route('admin.daily-time-record.download', $filters))->assertDownload('DTR-all-2026-12-01-to-2026-12-15.csv');
    expect($csv->streamedContent())
        ->toContain('Employee code', "'=Employee sample", '2026-12-03', 'OB Office visit @ City Hall')
        ->not->toContain($other->employee_code);

    $xlsx = $this->get(route('admin.daily-time-record.download', $filters + ['format' => 'xlsx']))
        ->assertDownload('DTR-all-2026-12-01-to-2026-12-15.xlsx');
    $parts = form48Parts($xlsx);
    $xml = $parts['xl/worksheets/sheet1.xml'];
    expect(simplexml_load_string($xml))->not->toBeFalse()
        ->and($xml)->toContain('B17:E17', 'K17:N17', 'OB Office visit @ City Hall', 'In Charge')
        ->and((string) form48Cells($xml)['A51']->is->t)->toBe('=Employee sample')
        ->and(isset($parts['xl/worksheets/sheet2.xml']))->toBeFalse();

    $this->assertDatabaseHas('audit_logs', ['action' => 'dtr.exported', 'workplace_id' => $employee->default_workplace_id]);
});

test('a Field Officer DTR includes approved Official Business spanning into the selected period', function () {
    $officer = employeeAt();
    $officer->user->update(['role' => UserRole::FieldOfficer]);
    OutsideWorkRecord::factory()->for($officer)->create([
        'work_date' => '2026-11-30',
        'work_end_date' => '2026-12-02',
        'period' => OfficialBusinessPeriod::Morning,
        'status' => RequestStatus::Approved,
        'activity_name' => 'Site visits',
        'location' => 'City Hall',
    ]);
    OutsideWorkRecord::factory()->for($officer)->create([
        'work_date' => '2026-12-03',
        'period' => OfficialBusinessPeriod::Afternoon,
        'status' => RequestStatus::Endorsed,
    ]);

    $response = $this->actingAs($officer->user)->get(route('attendance.daily-time-record', [
        'date_from' => '2026-12-01', 'date_to' => '2026-12-03',
    ]));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.morning', 'OB Site visits @ City Hall')
        ->where('rows.1.morning', 'OB Site visits @ City Hall')
        ->where('rows.2.morning', null)
        ->where('rows.2.afternoon', null));
});

test('employees review only their own DTR for both endpoints of the selected range', function () {
    $employee = employeeAt();
    $other = employeeAt();

    $arrival = AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'type' => AttendanceType::TimeIn,
        'effective_at' => '2026-11-30 08:12:00',
    ]);
    AttendanceRecord::factory()->create([
        'employee_id' => $employee->id,
        'workplace_id' => $employee->default_workplace_id,
        'type' => AttendanceType::TimeOut,
        'paired_time_in_id' => $arrival->id,
        'effective_at' => '2026-11-30 11:57:00',
    ]);
    OutsideWorkRecord::factory()->create([
        'employee_id' => $employee->id,
        'work_date' => '2026-12-01',
        'period' => OfficialBusinessPeriod::Afternoon,
        'status' => RequestStatus::Approved,
        'activity_name' => 'Site visit',
        'location' => 'Provincial office',
    ]);
    AttendanceRecord::factory()->create([
        'employee_id' => $other->id,
        'workplace_id' => $other->default_workplace_id,
        'type' => AttendanceType::TimeIn,
        'effective_at' => '2026-12-01 07:13:00',
    ]);

    $range = ['date_from' => '2026-11-30', 'date_to' => '2026-12-01'];

    $this->actingAs($employee->user)->get(route('attendance.daily-time-record', $range + [
        'employee_id' => $other->id,
        'workplace_id' => $other->default_workplace_id,
    ]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('employee/DailyTimeRecord')
            ->where('name', $employee->full_name)
            ->where('code', $employee->employee_code)
            ->where('period', 'November 30, 2026 - December 1, 2026')
            ->where('filters', $range)
            ->has('rows', 2)
            ->where('rows.0.date', '2026-11-30')
            ->where('rows.0.punches', ['8:12 AM', '11:57 AM', '', ''])
            ->where('rows.1.date', '2026-12-01')
            ->where('rows.1.punches', ['', '', '', ''])
            ->where('rows.1.afternoon', 'OB Site visit @ Provincial office'));

    $csv = $this->get(route('attendance.download-daily-time-record', $range + ['employee_id' => $other->id]))
        ->assertDownload('DTR-emp-001-2026-11-30-to-2026-12-01.csv');
    expect($csv->streamedContent())->toContain('8:12 AM', 'OB Site visit @ Provincial office')
        ->not->toContain('7:13 AM');

    $this->get(route('attendance.download-daily-time-record', $range + ['format' => 'print', 'employee_id' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page->component('Form48Print')
            ->where('name', $employee->full_name)
            ->where('crossesMonth', true)
            ->where('rows.14.cells.0.value', '11-30')
            ->where('rows.14.cells.1.value', '8:12 AM')
            ->where('rows.15.cells.0.value', '12-01')
            ->where('rows.15.cells.3.value', 'OB Site visit @ Provincial office'));

    $this->get(route('admin.daily-time-record.download', $range))->assertForbidden();
    $this->get(route('attendance.daily-time-record', ['date_from' => '2026-11-01', 'date_to' => '2026-12-02']))
        ->assertSessionHasErrors('date_to');

    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('attendance.daily-time-record', $range))->assertForbidden();
});
