<?php

use App\Enums\AttendanceType;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

test('HR Form 48 exports apply the default lunch only to a single Field Officer pair', function () {
    $fieldOfficer = employeeAt();
    $fieldOfficer->user->update(['role' => UserRole::FieldOfficer]);
    $opd = employeeAt($fieldOfficer->defaultWorkplace);
    $opd->user->update(['role' => UserRole::Opd]);

    foreach ([$fieldOfficer, $opd] as $employee) {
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
    $opdCsv = $this->get(route('admin.daily-time-record.download', ['employee_id' => $opd->id, ...$range]))->assertOk();
    expect($opdCsv->streamedContent())->toContain('5,"8:15 AM",,,"5:25 PM",,');

    $xlsx = $this->get(route('admin.daily-time-record.download', $fieldOfficerFilters + ['format' => 'xlsx']))->assertOk();
    $file = $xlsx->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($file))->toBeTrue();
    try {
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain(
            '<c r="C10" s="0" t="inlineStr"><is><t xml:space="preserve">12:00 PM</t>',
            '<c r="D10" s="0" t="inlineStr"><is><t xml:space="preserve">1:00 PM</t>',
        );
    } finally {
        $zip->close();
        unlink($file);
    }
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
    $csv = $this->get(route('admin.daily-time-record.download', $filters))->assertDownload('DTR-all-2026-12-01-to-2026-12-15.csv');
    expect($csv->streamedContent())
        ->toContain('Employee code', "'=Employee sample", '2026-12-03', 'OB Office visit @ City Hall')
        ->not->toContain($other->employee_code);

    $xlsx = $this->get(route('admin.daily-time-record.download', $filters + ['format' => 'xlsx']))
        ->assertDownload('DTR-all-2026-12-01-to-2026-12-15.xlsx');
    $file = $xlsx->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($file))->toBeTrue();
    try {
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        expect(simplexml_load_string($xml))->not->toBeFalse()
            ->and($xml)->toContain('B12:E12', 'K12:N12', 'OB Office visit @ City Hall', 'Employee signature', 'In Charge signature')
            ->and($zip->locateName('xl/worksheets/sheet2.xml'))->toBeFalse();
    } finally {
        $zip->close();
        unlink($file);
    }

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

    $this->get(route('admin.daily-time-record.download', $range))->assertForbidden();
    $this->get(route('attendance.daily-time-record', ['date_from' => '2026-11-01', 'date_to' => '2026-12-02']))
        ->assertSessionHasErrors('date_to');

    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('attendance.daily-time-record', $range))->assertForbidden();
});
