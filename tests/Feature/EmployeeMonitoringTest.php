<?php

use App\Enums\AttendanceSource;
use App\Enums\CorrectionType;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\CorrectionRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('HR totals separate issued and redeemed codes from punches and reconcile with the employee breakdown', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(9, 0));
    $employee = employeeAt();
    employeeAt($employee->defaultWorkplace);
    $other = employeeAt();
    $reviewer = User::factory()->humanResources()->create();
    $codes = AccessCode::factory()->issuedTo($employee);
    $used = $codes->create(['use_count' => 1, 'last_used_at' => now()]);
    $codes->create(['use_count' => 1, 'last_used_at' => now()]);
    $codes->expired()->create();
    $codes->revoked()->create();
    AccessCode::factory()->permanentFor($employee->defaultWorkplace)->create();
    AccessCodeRequest::factory()->for($employee)->create();
    AccessCodeRequest::factory()->for($employee)->create(['status' => RequestStatus::Rejected]);
    AccessCode::factory()->issuedTo($other)->create();
    $punch = AttendanceRecord::factory()->for($employee)->create(['access_code_id' => $used->id, 'geofence_status' => GeofenceStatus::Outside]);
    $this->actingAs($reviewer);
    $list = route('admin.employee-monitoring.index', ['workplace_id' => $employee->default_workplace_id, 'sort' => 'issued', 'direction' => 'desc']);
    $this->get($list)->assertInertia(fn (Assert $page) => $page->component('admin/EmployeeMonitoring')
        ->where('filters.month', '2026-12')->has('employees.data', 2)->where('employees.data.0.id', $employee->id)
        ->where('employees.data.0.counts.issued', 4)->where('employees.data.0.counts.used', 2)
        ->where('employees.data.0.counts.outside', 1)->where('employees.data.1.counts.issued', 0));
    $this->get(route('admin.employee-monitoring.index', ['search' => $other->employee_code]))
        ->assertInertia(fn (Assert $page) => $page->has('employees.data', 1)->where('employees.data.0.id', $other->id));
    $detail = route('admin.employee-monitoring.show', $employee);
    $this->get(route('admin.employees.show', $employee))->assertInertia(fn (Assert $page) => $page->where('monitoringUrl', $detail));
    $this->get($detail.'?view=used')->assertInertia(fn (Assert $page) => $page->component('admin/EmployeeMonitoringDetail')
        ->has('codes.data', 2)->where('codes.data.0.punch', null)->where('codes.data.1.punch', $punch->id)
        ->missing('codes.data.1.token')->missing('codes.data.1.code'));
    $this->get($detail.'?view=unused')->assertInertia(fn (Assert $page) => $page
        ->has('codes.data', 2)->where('codes.data.0.status', 'revoked')->where('codes.data.1.status', 'expired'));
    $this->get($detail.'?view=pending')->assertInertia(fn (Assert $page) => $page->has('codes.data', 1)->where('codes.data.0.status', 'pending'));
});

test('monitoring counts distinct outside workdays and excludes simulated, voided and correction punches', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(9, 0));
    $employee = employeeAt();
    $outside = AttendanceRecord::factory()->for($employee)->state(['workplace_id' => $employee->default_workplace_id, 'geofence_status' => GeofenceStatus::Outside]);
    $start = $outside->create();
    AttendanceRecord::factory()->timeOutFor($start)->create(['geofence_status' => GeofenceStatus::Outside, 'effective_at' => now()->addHours(8)]);
    $outside->create(['effective_at' => now()->subDay()]);
    $outside->create(['location_source' => LocationSource::Simulated]);
    $outside->create(['source' => AttendanceSource::Correction]);
    $outside->create(['voided_at' => now()]);
    $outside->create(['effective_at' => now()->subMonth()]);
    $unknown = $outside->create(['location_source' => LocationSource::None, 'geofence_status' => GeofenceStatus::Unverified]);
    $this->actingAs(User::factory()->humanResources()->create());
    $detail = route('admin.employee-monitoring.show', $employee);
    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('counts.outside', 3)->where('counts.outside_days', 2)->where('counts.unverified', 1)
        ->where('previous.outside', 1)->where('locations', null));
    $this->get($detail.'?view=outside')->assertInertia(fn (Assert $page) => $page
        ->has('locations.data', 3)->where('locations.data.0.photo_location', 'No photo'));
    $this->get($detail.'?view=unverified')->assertInertia(fn (Assert $page) => $page
        ->has('locations.data', 1)->where('locations.data.0.id', $unknown->id));
    $range = ['date_from' => '2026-12-15', 'date_to' => '2026-12-15'];
    $this->get(route('admin.employee-monitoring.index', $range))->assertInertia(fn (Assert $page) => $page
        ->where('employees.data.0.counts.outside', 2));
    $this->get(route('admin.employee-monitoring.show', [$employee, ...$range]))->assertInertia(fn (Assert $page) => $page
        ->where('counts.outside', 2)->where('previous.outside', 1)->where('periodEnd', '2026-12-15'));
    $this->get(route('admin.employee-monitoring.show', [$employee, ...$range, 'view' => 'outside']))->assertInertia(fn (Assert $page) => $page
        ->has('locations.data', 2));
});

test('completed corrections count once in the affected work month even for paired changes', function () {
    $this->travelTo(now()->setDate(2027, 1, 5)->setTime(10, 0));
    $employee = employeeAt();
    $reviewer = User::factory()->humanResources()->create();
    $start = AttendanceRecord::factory()->for($employee)->create(['effective_at' => now()->subMonth(), 'source' => AttendanceSource::Correction]);
    AttendanceRecord::factory()->timeOutFor($start)->create(['effective_at' => now()->subMonth()->addHours(7), 'source' => AttendanceSource::Correction]);
    $approved = CorrectionRequest::factory()->for($employee)->create([
        'type' => CorrectionType::MissingTimeIn, 'resulting_attendance_record_id' => $start->id,
        'status' => RequestStatus::Approved, 'reviewed_at' => now(), 'reviewed_by' => $reviewer->id,
        'proposed_time' => $start->effective_at, 'proposed_end_time' => $start->effective_at->copy()->addHours(7),
    ]);
    CorrectionRequest::factory()->for($employee)->create(['status' => RequestStatus::Endorsed, 'proposed_time' => $start->effective_at]);
    $detail = route('admin.employee-monitoring.show', $employee);
    $this->actingAs($reviewer)->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('counts.corrections', 0)->where('previous.corrections', 1));
    $this->get($detail.'?month=2026-12&view=corrections')->assertInertia(fn (Assert $page) => $page
        ->has('corrections.data', 1)->where('corrections.data.0.id', $approved->id)
        ->where('corrections.data.0.reviewer', $reviewer->name)->where('corrections.data.0.record', $start->id));
});

test('monitoring validates sorting, period and detail view', function () {
    $employee = employeeAt();
    $this->actingAs(User::factory()->humanResources()->create());
    $this->get(route('admin.employee-monitoring.index', ['month' => '2026-13', 'sort' => 'email', 'direction' => 'invalid']))
        ->assertSessionHasErrors(['month', 'sort', 'direction']);
    $this->get(route('admin.employee-monitoring.show', [$employee, 'view' => 'invalid']))->assertSessionHasErrors('view');
    $this->get(route('admin.employee-monitoring.index', ['date_from' => '2026-11-01', 'date_to' => '2026-12-15']))->assertSessionHasErrors('date_to');
});

test('employee monitoring is restricted to HR even for attendance reviewers', function (UserRole $role) {
    $employee = employeeAt();
    $viewer = User::factory()->create(['role' => $role, 'workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($viewer)->get(route('admin.employee-monitoring.index'))->assertForbidden();
    $this->get(route('admin.employee-monitoring.show', $employee))->assertForbidden();
})->with([UserRole::Employee, UserRole::Admin, UserRole::ClusterHead, UserRole::ProvincialDirector]);
