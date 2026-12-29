<?php

use App\Enums\AccessCodeUseResult;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('reviewers can open the requester profile picture from pending and reviewed code requests', function (UserRole $role) {
    $employee = employeeAt();
    $path = 'profile-pictures/requester.jpg';
    Storage::fake('local')->put($path, 'requester image');
    $employee->user->forceFill(['profile_picture_path' => $path])->save();
    $picture = $employee->user->avatarUrl();
    $ticket = AccessCodeRequest::factory()->for($employee)->create();
    $reviewer = User::factory()->create(['role' => $role, 'workplace_id' => $role === UserRole::ClusterHead ? $employee->default_workplace_id : null]);
    $this->actingAs($reviewer)->get(route('admin.access-codes.index'))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.avatar', $picture)->missing('requests.data.0.profile_picture_path'));
    expect($this->get($picture)->assertOk()->streamedContent())->toBe('requester image');
    $this->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])->assertRedirect();
    $this->get(route('admin.access-codes.index', ['history' => 1]))->assertInertia(fn (Assert $page) => $page->where('requests.data.0.avatar', $picture));
    $this->get(route('admin.access-codes.show', AccessCode::sole()))->assertInertia(fn (Assert $page) => $page->where('accessCode.avatar', $picture));
    $this->actingAs(User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => Workplace::factory()]))
        ->get($picture)->assertForbidden();
})->with([UserRole::HumanResources, UserRole::ClusterHead]);

test('an employee requests one personal code and either reviewer can grant it once', function (UserRole $role) {
    $employee = employeeAt();
    $other = employeeAt($employee->defaultWorkplace);
    $reviewer = User::factory()->create(['role' => $role, 'workplace_id' => $role === UserRole::ClusterHead ? $employee->default_workplace_id : null]);
    $payload = ['reason' => 'QR is damaged', 'employee_id' => $other->id, 'workplace_id' => Workplace::factory()->create()->id];

    $this->actingAs($employee->user)->post(route('attendance.request-access-code'), $payload)->assertRedirectToRoute('dashboard');
    $ticket = AccessCodeRequest::sole();
    expect($ticket)->employee_id->toBe($employee->id)->workplace_id->toBe($employee->default_workplace_id)
        ->status->toBe(RequestStatus::Pending);
    $this->post(route('attendance.request-access-code'), $payload)->assertSessionHasErrors('reason');
    $this->assertDatabaseCount('access_codes', 0);
    $this->assertDatabaseCount('access_code_requests', 1);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('accessRequest.status', 'pending')->where('accessRequest.code', null));

    $this->actingAs($reviewer)->get(route('admin.access-codes.index'))->assertInertia(fn (Assert $page) => $page
        ->where('pendingCount', 1)->where('requests.data.0.reason', 'QR is damaged')->where('requests.data.0.avatar', null));
    $this->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])->assertRedirect();
    $this->post(route('admin.access-codes.review', $ticket), ['decision' => 'reject'])->assertSessionHasErrors('decision');
    $code = AccessCode::sole();
    expect($ticket->refresh())->status->toBe(RequestStatus::Approved)->access_code_id->toBe($code->id)
        ->reviewed_by->toBe($reviewer->id);
    $this->assertDatabaseHas('audit_logs', ['action' => 'access_code.approved', 'user_id' => $reviewer->id]);

    $this->actingAs($other->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('accessRequest', null));
    $this->postJson(route('attendance.access'), ['code' => $code->code])->assertUnprocessable();
    $this->actingAs($employee->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('accessRequest.code', $code->code)->where('accessRequest.status', 'approved'));
    $this->post(route('attendance.request-access-code'), $payload)->assertSessionHasErrors('reason');
    $this->postJson(route('attendance.access'), ['code' => $code->code])->assertOk();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('accessRequest.code', $code->code)->where('accessRequest.status', 'approved'));
    $this->postJson(route('attendance.access'), ['code' => $code->code])->assertOk();
    Storage::fake('local');
    $this->postJson(route('attendance.store'), ['type' => 'time_in', 'photo' => fakeSelfie(320, 320), ...insideLocation($employee->defaultWorkplace)])
        ->assertCreated();
    $this->postJson(route('attendance.access'), ['code' => $code->code])->assertUnprocessable()
        ->assertJsonValidationErrors(['code' => AccessCodeUseResult::Used->message()]);
    expect($code->fresh()->use_count)->toBe(1);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('accessRequest.status', 'used')->where('accessRequest.code', null));
    $this->post(route('attendance.request-access-code'), $payload)->assertRedirectToRoute('dashboard');
})->with([UserRole::ClusterHead, UserRole::HumanResources]);

test('repeated checks allow one saved punch even with an earlier valid session ticket', function () {
    Storage::fake('local');
    $employee = employeeAt();
    $hr = User::factory()->humanResources()->create();
    $code = scanWorkplaceCode($this, $employee);
    $earlierTicket = session('dtr.attendance_ticket');

    $this->postJson(route('attendance.access'), ['code' => $code->code])->assertOk();
    $this->actingAs($hr)->get(route('admin.access-codes.show', $code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('accessCode.status', 'approved')->where('attendance', null)
            ->has('checks', 2)->where('checks.0.result', 'accepted')->where('checks.1.result', 'accepted'));

    $location = insideLocation($employee->defaultWorkplace);
    $this->actingAs($employee->user)->postJson(route('attendance.store'), [
        'type' => 'time_in', 'photo' => fakeSelfie(320, 320), ...$location,
    ])->assertCreated();
    $this->withSession(['dtr.attendance_ticket' => $earlierTicket])->postJson(route('attendance.store'), [
        'type' => 'time_out', 'photo' => fakeSelfie(320, 320), ...$location,
    ])->assertUnprocessable()->assertJsonValidationErrors(['code' => AccessCodeUseResult::Used->message()]);

    $record = AttendanceRecord::sole();
    expect($record->access_code_id)->toBe($code->id);
    expect($code->fresh()->use_count)->toBe(1);
    $this->actingAs($hr)->get(route('admin.access-codes.show', $code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('accessCode.status', 'used')->has('checks', 2)
            ->where('attendance.transaction', $record->transaction_number)
            ->where('attendance.type', 'TIME-IN')->where('attendance.voided', false));

    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $employee->default_workplace_id]);
    $this->actingAs($head)->get(route('admin.access-codes.show', $code))
        ->assertInertia(fn (Assert $page) => $page->where('accessCode.status', 'used')->missing('attendance')->missing('checks'));
});

test('a cluster head cannot see or decide another workplace’s tickets or revoke its codes', function () {
    $employee = employeeAt();
    $ticket = AccessCodeRequest::factory()->for($employee)->create();
    $code = AccessCode::factory()->issuedTo($employee)->create();
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => Workplace::factory()]);

    $this->actingAs($head)->get(route('admin.access-codes.index'))->assertInertia(fn (Assert $page) => $page
        ->where('pendingCount', 0)->has('requests.data', 0));
    $this->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])->assertNotFound();
    $this->get(route('admin.access-codes.show', $code))->assertNotFound();
    $this->post(route('admin.access-codes.revoke', $code))->assertNotFound();
    expect($ticket->fresh()->status)->toBe(RequestStatus::Pending);
    expect($code->fresh()->revoked_at)->toBeNull();
});

test('Field Officer and Program Coordinator codes go to their own reviewer even when sharing an office', function () {
    $field = employeeAt();
    $field->user->update(['role' => UserRole::FieldOfficer]);
    $coordinator = employeeAt($field->defaultWorkplace);
    $coordinator->user->update(['role' => UserRole::ProgramCoordinator]);
    $fieldRequest = AccessCodeRequest::factory()->for($field)->create();
    $coordinatorRequest = AccessCodeRequest::factory()->for($coordinator)->create();
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $field->default_workplace_id]);
    $hr = User::factory()->humanResources()->create();

    foreach ([[$head, $fieldRequest, $coordinatorRequest, $hr], [$hr, $coordinatorRequest, $fieldRequest, $head]] as [$reviewer, $assigned, $other, $unassigned]) {
        $this->actingAs($reviewer)->get(route('admin.access-codes.index'))->assertInertia(fn (Assert $page) => $page
            ->where('pendingCount', 1)->where('requests.data.0.id', $assigned->id));
        $this->post(route('admin.access-codes.review', $other), ['decision' => 'reject'])->assertNotFound();
        $this->post(route('admin.access-codes.review', $assigned), ['decision' => 'approve'])->assertRedirect();
        expect($assigned->refresh()->reviewed_by)->toBe($reviewer->id);
        $this->actingAs($unassigned)->post(route('admin.access-codes.revoke', $assigned->accessCode))->assertNotFound();
    }
});

test('office admins and directors cannot grant codes', function (UserRole $role) {
    $ticket = AccessCodeRequest::factory()->create();
    $user = User::factory()->create(['role' => $role, 'workplace_id' => $ticket->workplace_id]);
    $this->actingAs($user)->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])->assertForbidden();
    $this->assertDatabaseCount('access_codes', 0);
})->with([UserRole::Admin, UserRole::ProvincialDirector]);

test('rejection explains the decision and allows a fresh request', function () {
    $employee = employeeAt();
    $ticket = AccessCodeRequest::factory()->for($employee)->create();
    $hr = User::factory()->humanResources()->create();

    $this->actingAs($hr)->post(route('admin.access-codes.review', $ticket), ['decision' => 'return'])->assertSessionHasErrors('decision');
    $this->post(route('admin.access-codes.review', $ticket), ['decision' => 'reject', 'notes' => 'Scan at reception.'])->assertRedirect();
    $this->assertDatabaseCount('access_codes', 0);
    $this->actingAs($employee->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('accessRequest.status', 'rejected')->where('accessRequest.notes', 'Scan at reception.'));
    $this->post(route('attendance.request-access-code'), ['reason' => 'Still unavailable'])->assertRedirectToRoute('dashboard');
    $this->assertDatabaseCount('access_code_requests', 2);
});

test('requests require a reason and an active assignment through approval', function () {
    $employee = employeeAt();
    $this->actingAs($employee->user)->post(route('attendance.request-access-code'))->assertSessionHasErrors('reason');
    $ticket = AccessCodeRequest::factory()->for($employee)->create();
    $employee->defaultWorkplace->update(['is_active' => false]);
    $this->post(route('attendance.request-access-code'), ['reason' => 'No QR'])->assertSessionHasErrors(['reason' => 'Ask HR to assign an active workplace first.']);
    $this->actingAs(User::factory()->humanResources()->create())
        ->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])->assertSessionHasErrors('decision');
    $this->assertDatabaseCount('access_codes', 0);
});

test('codes remain bound to the original account and assignment', function () {
    $employee = employeeAt();
    $code = AccessCode::factory()->issuedTo($employee)->create();
    $employee->update(['default_workplace_id' => Workplace::factory()->create()->id]);
    $this->actingAs($employee->user)->postJson(route('attendance.access'), ['code' => $code->code])->assertUnprocessable();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('accessRequest', null));

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirectToRoute('home');
    $replacement = User::factory()->create();
    $employee->update(['user_id' => $replacement->id, 'default_workplace_id' => $code->workplace_id]);
    $this->actingAs($replacement)->postJson(route('attendance.access'), ['code' => $code->code])->assertUnprocessable();
    expect($code->fresh()->use_count)->toBe(0);
});

test('legacy shared codes cannot be used and permanent QR signs still work repeatedly', function () {
    $employee = employeeAt();
    $legacy = AccessCode::factory()->for($employee->defaultWorkplace)->create();
    $qr = AccessCode::factory()->permanentFor($employee->defaultWorkplace)->create();

    $this->actingAs($employee->user)->postJson(route('attendance.access'), ['code' => $legacy->code])->assertUnprocessable();
    $this->postJson(route('attendance.access'), ['code' => $qr->qrPayload()])->assertOk();
    $this->postJson(route('attendance.access'), ['code' => $qr->qrPayload()])->assertOk();
    expect($qr->fresh()->use_count)->toBe(2);
});

test('reviewing the last access request on a page returns to the nearest populated page', function () {
    $employee = employeeAt();
    $tickets = AccessCodeRequest::factory()->for($employee)->count(16)->create();
    $filters = ['workplace' => $employee->default_workplace_id, 'page' => 2];
    $url = route('admin.access-codes.index', $filters);
    $this->actingAs(User::factory()->humanResources()->create())->get($url)
        ->assertInertia(fn (Assert $page) => $page->where('requests.current_page', 2)->has('requests.data', 1));
    $this->post(route('admin.access-codes.review', [$tickets->last(), 'page' => 2]), ['decision' => 'reject', 'workplace' => $employee->default_workplace_id])->assertRedirect($url);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('requests.current_page', 1)->has('requests.data', 15));
});
