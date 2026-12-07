<?php

use App\Enums\AttendanceType;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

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
            ->where('selection.period', 'November 1-15, 2026')
            ->has('selection.rows', 15)
            ->where('selection.rows.0.fullDay', 'SUNDAY')
            ->where('selection.rows.2.fullDay', 'OB Site visit @ Provincial office')
            ->where('selection.rows.4.punches', ['8:52 AM', '', '', '5:53 PM'])
            ->where('selection.rows.5.morning', 'OB Training @ Provincial office')
            ->where('selection.rows.8.afternoon', 'OB Conference @ Provincial office')
            ->where('selection.rows.9.punches', ['8:15 AM', '12:05 PM', '1:01 PM', '5:15 PM']));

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

test('office admins cannot export another office and PD monitoring cannot export', function () {
    $employee = employeeAt();
    $other = employeeAt();
    $admin = User::factory()->admin()->create(['workplace_id' => $other->default_workplace_id]);
    $filters = ['employee_id' => $employee->id, 'date_from' => '2026-11-01', 'date_to' => '2026-11-15'];

    $this->actingAs($admin)->get(route('admin.daily-time-record.download', $filters))->assertNotFound();
    $this->actingAs(User::factory()->create(['role' => UserRole::ProvincialDirector]))
        ->get(route('admin.daily-time-record.download', $filters))->assertForbidden();
    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.daily-time-record.download', $filters))->assertSuccessful();
});
