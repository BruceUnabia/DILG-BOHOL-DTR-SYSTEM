<?php

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('monitoring counts requests once across status, workplace and employee views', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(10, 0));
    $employee = employeeAt();
    $second = employeeAt($employee->defaultWorkplace);
    $other = employeeAt();
    $codes = AccessCode::factory()->issuedTo($employee);
    $codes->expired()->create(['use_count' => 1, 'last_used_at' => now()]);
    $codes->revoked()->create();
    $codes->expired()->create();
    $codes->create();
    AccessCodeRequest::factory()->for($second)->create();
    AccessCodeRequest::factory()->for($second)->create(['status' => RequestStatus::Rejected]);
    AccessCodeRequest::factory()->for($other)->create();
    AccessCodeRequest::factory()->for($employee)->create(['created_at' => today()->subMonth()]);
    $permanent = AccessCode::factory()->permanentFor($employee->defaultWorkplace)->create();
    AccessCodeRequest::factory()->for($employee)->create(['access_code_id' => $permanent->id, 'status' => RequestStatus::Approved]);
    $office = $employee->default_workplace_id;
    $employee->update(['default_workplace_id' => $other->default_workplace_id]);
    $this->actingAs(User::factory()->humanResources()->create());
    $this->get(route('admin.access-code-monitoring.index', ['tab' => 'workplaces', 'sort' => 'issued', 'direction' => 'desc']))
        ->assertInertia(fn (Assert $page) => $page->component('admin/AccessCodeMonitoring')
            ->where('summary.total', 7)->where('summary.issued', 4)->where('summary.pending', 2)
            ->where('summary.active', 1)->where('summary.revoked', 1)->where('summary.expired', 1)
            ->where('summary.used', 1)->where('summary.rejected', 1)
            ->has('results.data', 2)->where('results.data.0.workplace_id', $office)->where('results.data.0.requesters', 2)
            ->where('results.data.0.total', 6));
    $this->get(route('admin.access-code-monitoring.index', ['tab' => 'employees', 'workplace_id' => $office, 'sort' => 'total', 'direction' => 'desc']))
        ->assertInertia(fn (Assert $page) => $page->has('results.data', 2)->where('results.data.0.employee_id', $employee->id)
            ->where('results.data.0.issued', 4)->where('summary.total', 6));
    $this->get(route('admin.access-code-monitoring.index', ['outcome' => 'unused', 'search' => $employee->employee_code]))
        ->assertInertia(fn (Assert $page) => $page->has('results.data', 3)->where('summary.used', 0));
    $this->get(route('admin.access-code-monitoring.index', ['date_from' => '2026-11-15', 'date_to' => '2026-11-15', 'employee_id' => $employee->id]))
        ->assertInertia(fn (Assert $page) => $page->has('results.data', 1)->where('summary.pending', 1));
    $this->get(route('admin.access-code-monitoring.show', $permanent->accessRequest))->assertNotFound();
});

test('combined filters distinguish a redeemed code from a completed attendance punch', function () {
    $employee = employeeAt();
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]);
    $issued = AccessCode::factory()->issuedTo($employee);
    $linked = $issued->create(['use_count' => 1, 'last_used_at' => now()]);
    $unlinked = $issued->create(['use_count' => 1, 'last_used_at' => now()]);
    $unlinked->accessRequest->forceFill(['reviewed_by' => $head->id])->save();
    $punch = AttendanceRecord::factory()->for($employee)->create(['access_code_id' => $linked->id]);
    AttendanceRecord::factory()->for($employee)->create(['access_code_id' => $unlinked->id, 'voided_at' => now()]);
    $this->actingAs(User::factory()->humanResources()->create());
    $filters = ['search' => '#'.$unlinked->accessRequest->id, 'workplace_id' => $head->workplace_id,
        'employee_id' => $employee->id, 'reviewer_id' => $head->id, 'outcome' => 'no_punch', 'status' => 'issued'];
    $this->get(route('admin.access-code-monitoring.index', $filters))->assertInertia(fn (Assert $page) => $page
        ->has('results.data', 1)->where('results.data.0.id', $unlinked->accessRequest->id)
        ->where('results.data.0.punch_id', null)->where('results.data.0.reviewer', $head->name));
    $this->get(route('admin.access-code-monitoring.index', ['outcome' => 'recorded']))->assertInertia(fn (Assert $page) => $page
        ->has('results.data', 1)->where('results.data.0.punch_id', $punch->id));
    $this->get(route('admin.access-code-monitoring.index', ['status' => 'expired']))->assertInertia(fn (Assert $page) => $page
        ->has('results.data', 0)->where('summary.total', 0)
        ->where('statusTotals.used', 2)->where('statusTotals.expired', 0));
    $this->get(route('admin.access-code-monitoring.index', ['status' => 'pending', 'outcome' => 'recorded']))
        ->assertInertia(fn (Assert $page) => $page->where('summary.total', 0)
            ->where('statusTotals.total', 1)->where('statusTotals.used', 1));
});

test('the director sees attendance evidence without access to code secrets, reasons, notes or decisions', function () {
    $employee = employeeAt();
    $employee->user->forceFill(['profile_picture_path' => 'profile-pictures/requester.jpg'])->save();
    $hr = User::factory()->humanResources()->create();
    $director = User::factory()->create(['role' => UserRole::ProvincialDirector]);
    $code = AccessCode::factory()->issuedTo($employee)->create(['use_count' => 1, 'last_used_at' => now()]);
    $ticket = $code->accessRequest;
    $ticket->forceFill(['reviewed_by' => $hr->id, 'reason' => 'Private reason', 'review_notes' => 'Internal decision'])->save();
    $record = AttendanceRecord::factory()->for($employee)->create(['access_code_id' => $code->id]);
    AttendancePhoto::factory()->for($record, 'attendanceRecord')->create(['storage_path' => 'attendance-captures/sample.jpg']);
    $detail = route('admin.access-code-monitoring.show', $ticket);
    $this->actingAs($director)->get($detail)->assertOk()
        ->assertDontSee('Private reason')->assertDontSee('Internal decision')->assertDontSee($code->code)->assertDontSee($code->token)
        ->assertInertia(fn (Assert $page) => $page->where('detail.avatar', $employee->user->avatarUrl())
            ->where('results.data.0.avatar', $employee->user->avatarUrl())->where('detail.code_status', 'used')
            ->where('detail.attendance.id', $record->id)->where('detail.attendance.has_photo', true)
            ->missing('detail.notes')->missing('detail.reason')->missing('detail.code')->missing('results.data.0.reason'));
    $this->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])->assertForbidden();
    $this->post(route('admin.access-codes.review', $ticket), ['decision' => 'reject'])->assertForbidden();
    $this->post(route('admin.access-codes.revoke', $code))->assertForbidden();
    $this->actingAs($hr)->get($detail)->assertDontSee($code->token)->assertDontSee($code->code)
        ->assertInertia(fn (Assert $page) => $page->where('detail.reason', 'Private reason')->where('detail.notes', 'Internal decision'));
});

test('only HR and the director have access to the monitoring report and ticket details', function (UserRole $role) {
    $ticket = AccessCodeRequest::factory()->create();
    $this->actingAs(User::factory()->create(['role' => $role, 'workplace_id' => $ticket->workplace_id]))
        ->get(route('admin.access-code-monitoring.index'))->assertForbidden();
    $this->get(route('admin.access-code-monitoring.show', $ticket))->assertForbidden();
})->with([UserRole::Employee, UserRole::Admin, UserRole::ClusterHead]);

test('pagination preserves the selected filters and summary counts the whole period', function () {
    $employee = employeeAt();
    AccessCodeRequest::factory()->for($employee)->count(21)->create();
    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.access-code-monitoring.index', ['employee_id' => $employee->id, 'status' => 'pending', 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('results.data', 1)->where('summary.pending', 21)
            ->where('results.prev_page_url', fn (string $url) => str_contains($url, 'status=pending') && str_contains($url, 'employee_id='.$employee->id)));
});

test('monitoring validates the requested date window and restricts sort fields to the selected view', function () {
    $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.access-code-monitoring.index', ['sort' => 'token', 'status' => 'bad', 'date_from' => '2026-12-31', 'date_to' => '2026-12-01']))
        ->assertSessionHasErrors(['sort', 'status', 'date_to']);
});
