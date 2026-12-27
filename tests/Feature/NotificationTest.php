<?php

use App\Enums\GeofenceStatus;
use App\Enums\PhotoUploadStatus;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\CorrectionRequest;
use App\Models\OutsideWorkRecord;
use App\Models\User;

test('notifications require authentication and an active account', function () {
    $this->getJson(route('notifications'))->assertUnauthorized();
    $this->actingAs(User::factory()->create(['is_active' => false]))->getJson(route('notifications'))->assertUnauthorized();
});

test('review notifications follow assignments, return paths and HR endorsement rules', function () {
    $employee = employeeAt();
    $field = employeeAt($employee->defaultWorkplace);
    $field->user->update(['role' => UserRole::FieldOfficer]);
    $opd = employeeAt();
    $opd->user->update(['role' => UserRole::Opd]);
    $other = employeeAt();
    $other->user->update(['role' => UserRole::FieldOfficer]);
    foreach ([$field, $other] as $officer) {
        AccessCodeRequest::factory()->for($officer)->create();
        OutsideWorkRecord::factory()->for($officer)->create();
    }
    CorrectionRequest::factory()->for($employee)->create();
    CorrectionRequest::factory()->for($field)->create(['status' => RequestStatus::Returned]);
    CorrectionRequest::factory()->for($field)->create(['status' => RequestStatus::Endorsed]);
    OutsideWorkRecord::factory()->for($opd)->create();
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $field->default_workplace_id]);
    $this->actingAs($head)->getJson(route('notifications'))->assertOk()->assertJsonCount(3)
        ->assertJsonPath('codes.count', 1)->assertJsonPath('business-awaiting.count', 1)
        ->assertJsonPath('corrections-review.count', 2);
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($admin)->getJson(route('notifications'))->assertJsonCount(1)->assertJsonPath('corrections-review.count', 1);
    $this->actingAs(User::factory()->humanResources()->create())->getJson(route('notifications'))
        ->assertJsonMissingPath('codes')->assertJsonPath('business-awaiting.count', 1)
        ->assertJsonMissingPath('corrections-review');
});

test('only the employee sees their own request outcomes and missing time out', function (UserRole $role) {
    $employee = employeeAt();
    $employee->user->update(['role' => $role]);
    $this->actingAs($employee->user)->getJson(route('notifications'))->assertJsonCount(0);
    AttendanceRecord::factory()->for($employee)->create(['effective_at' => today()->subDay()]);
    OutsideWorkRecord::factory()->for($employee)->create(['status' => RequestStatus::Approved, 'reviewed_at' => now()]);
    CorrectionRequest::factory()->for($employee)->create(['status' => RequestStatus::Rejected, 'reviewed_at' => now()]);
    $this->getJson(route('notifications'))->assertJsonPath('missing.count', 1)
        ->assertJsonPath('business-approved.count', 1)->assertJsonPath('corrections-rejected.count', 1)
        ->assertJsonStructure(['business-approved' => ['version', 'href']]);
    $this->travel(8)->days();
    $this->getJson(route('notifications'))->assertJsonMissingPath('business-approved')->assertJsonMissingPath('corrections-rejected');
    $this->actingAs(employeeAt()->user)->getJson(route('notifications'))->assertJsonCount(0);
})->with([UserRole::Employee, UserRole::FieldOfficer, UserRole::Opd]);

test('monitoring alerts and failed photo transfers respect role permissions', function () {
    AttendanceRecord::factory()->create(['geofence_status' => GeofenceStatus::Outside]);
    AttendanceRecord::factory()->create(['geofence_status' => GeofenceStatus::Unverified]);
    AttendanceRecord::factory()->create(['effective_at' => today()->subDay()]);
    OutsideWorkRecord::factory()->create();
    AttendancePhoto::factory()->create(['storage_path' => 'attendance-captures/test.jpg', 'upload_status' => PhotoUploadStatus::Failed]);
    AccessCode::factory()->issuedTo(employeeAt())->create(['use_count' => 1, 'last_used_at' => now()]);
    $alerts = $this->actingAs(User::factory()->humanResources()->create())->getJson(route('notifications'))
        ->assertJsonPath('outside.count', 1)->assertJsonPath('drive.count', 1)
        ->assertJsonPath('unmatched.count', 1)->assertJsonPath('gps.count', 1)->assertJsonPath('timeouts.count', 1);
    foreach ($alerts->json() as $alert) {
        $this->get($alert['href'])->assertOk();
    }
    $this->assertSame(route('admin.map', ['date_from' => today()->toDateString(), 'date_to' => today()->toDateString(), 'geofence_status' => 'outside'], false), $alerts->json('outside.href'));
    $director = User::factory()->create(['role' => UserRole::ProvincialDirector]);
    $this->actingAs($director)->getJson(route('notifications'))->assertJsonPath('outside.count', 1)
        ->assertJsonPath('business-awaiting.count', 1)->assertJsonStructure(['business-awaiting' => ['version']])
        ->assertJsonMissingPath('drive')->assertJsonMissingPath('codes');
});

test('access code notifications clear after revocation and never include the code', function () {
    $employee = employeeAt();
    $ticket = AccessCodeRequest::factory()->for($employee)->create();
    $hr = User::factory()->humanResources()->create();
    $this->actingAs($hr)->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])->assertRedirect();
    $code = $ticket->refresh()->accessCode;
    $this->getJson(route('notifications'))->assertJsonMissingPath('codes');
    $this->actingAs($employee->user)->getJson(route('notifications'))->assertJsonPath('code-ready.count', 1)
        ->assertDontSee($code->code)->assertDontSee($code->token);
    $this->actingAs($hr)->post(route('admin.access-codes.revoke', $code))->assertRedirect();
    $this->actingAs($employee->user)->getJson(route('notifications'))->assertJsonMissingPath('code-ready')
        ->assertJsonPath('code-update.count', 1);
});
