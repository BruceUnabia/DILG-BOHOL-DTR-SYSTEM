<?php

use App\Enums\AttendanceSource;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Models\AttendanceRecord;
use App\Models\CorrectionRequest;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('history uses the DTR workday and filters only the signed-in employee punches', function () {
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
    $employee = employeeAt();
    $records = AttendanceRecord::factory()->for($employee)->state(['workplace_id' => $employee->default_workplace_id]);
    $start = $records->create(['effective_at' => today()->subDay()->setTime(8, 0)]);
    $end = AttendanceRecord::factory()->timeOutFor($start)->create(['effective_at' => today()->subDay()->setTime(17, 0)]);
    $missing = $records->create(['effective_at' => today()->subDays(3)]);
    $voided = $records->create(['voided_at' => now()]);
    $added = $records->create(['source' => AttendanceSource::Correction, 'effective_at' => today()->subMonth()]);
    CorrectionRequest::factory()->for($employee)->for($missing, 'attendanceRecord')->create(['status' => RequestStatus::Endorsed]);
    AttendanceRecord::factory()->create(['effective_at' => today()->subDays(3)]);
    $this->actingAs($employee->user)->get(route('attendance.history', ['month' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 4)
            ->where('records.data.0.id', $voided->id)->where('records.data.1.id', $end->id)
            ->where('records.data.3.latest_correction_status', 'endorsed')
            ->missing('records.data.3.geofence_status')->missing('records.data.3.review_notes'));
    foreach (['open' => $missing, 'missing' => $missing, 'voided' => $voided, 'correction' => $added] as $status => $expected) {
        $this->get(route('attendance.history', ['status' => $status, 'month' => $status === 'correction' ? '2026-11' : '2026-12']))->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $expected->id));
    }
    $this->get(route('attendance.history', ['type' => 'time_out', 'status' => 'adjusted']))
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $end->id));
    $this->get(route('attendance.history', ['month' => 'invalid', 'type' => 'clock', 'status' => 'bad']))->assertSessionHasErrors(['month', 'type', 'status']);
});

test('official business periods have consistent half-day labels for applicants and reviewers', function () {
    $employee = employeeAt();
    OutsideWorkRecord::factory()->for($employee)->create(['period' => OfficialBusinessPeriod::Morning]);
    OutsideWorkRecord::factory()->for($employee)->create(['period' => OfficialBusinessPeriod::Afternoon]);
    $this->actingAs($employee->user)->get(route('outside-work.index'))->assertInertia(fn (Assert $page) => $page
        ->where('periods.0.label', 'Whole Day')->where('periods.1.value', 'morning')->where('periods.2.value', 'afternoon')
        ->where('records.data.0.period', 'Half-day Afternoon')->where('records.data.1.period', 'Half-day Morning'));
    $this->actingAs(User::factory()->humanResources()->create())->get(route('admin.outside-work.index'))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.period', 'Half-day Afternoon')->where('records.data.1.period', 'Half-day Morning'));
});
