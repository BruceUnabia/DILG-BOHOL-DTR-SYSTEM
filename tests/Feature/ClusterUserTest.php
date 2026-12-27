<?php

use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->officer = employeeAt();
    $this->officer->user->update(['role' => UserRole::FieldOfficer]);
    $this->head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $this->officer->default_workplace_id]);
});

test('cluster users search shows only assigned officers and today’s attendance', function () {
    $officer = $this->officer;
    $officer->update(['full_name' => 'Lina Reyes', 'department' => 'Operations', 'position' => 'Officer II']);
    employeeAt($officer->defaultWorkplace);
    $other = employeeAt();
    $other->user->update(['role' => UserRole::FieldOfficer]);
    AttendanceRecord::factory()->for($officer)->for($officer->defaultWorkplace)->create(['effective_at' => today()->setTime(8, 15)]);
    AttendanceRecord::factory()->for($officer)->for($officer->defaultWorkplace)->create(['effective_at' => today()->subDay(), 'type' => AttendanceType::TimeOut]);

    $this->actingAs($this->head);
    foreach (['', 'reyes', $officer->employee_code] as $search) {
        $this->get(route('admin.users.index', ['search' => $search]))->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')->has('users.data', 1)->where('users.data.0.name', 'Lina Reyes')
            ->where('users.data.0.department', 'Operations')->where('users.data.0.position', 'Officer II')
            ->where('users.data.0.email', $officer->user->email)->missing('users.data.0.face_template')
            ->where('users.data.0.timeIn', '8:15 AM')->where('users.data.0.timeOut', null));
    }
    $this->get(route('admin.users.index', ['search' => 'nonexistent']))->assertInertia(fn (Assert $page) => $page->has('users.data', 0));
    $this->get(route('admin.workplaces.show', $officer->defaultWorkplace))
        ->assertInertia(fn (Assert $page) => $page->where('officerCount', 1));
});

test('only cluster heads can use the directory', function () {
    $this->actingAs(User::factory()->humanResources()->create());
    $this->get(route('admin.users.index'))->assertForbidden();
});

test('the directory shows request status without exposing request details or issuing codes', function () {
    $this->actingAs($this->officer->user)->post(route('attendance.request-access-code'), ['reason' => 'Camera broken']);
    $this->actingAs($this->head)->get(route('admin.users.index'))->assertInertia(fn (Assert $page) => $page
        ->where('users.data.0.status', 'pending')->missing('users.data.0.reason')->missing('users.data.0.code'));
    $this->post('/admin/users/'.$this->officer->id.'/grant')->assertNotFound();
    $this->assertDatabaseCount('access_codes', 0);
});
