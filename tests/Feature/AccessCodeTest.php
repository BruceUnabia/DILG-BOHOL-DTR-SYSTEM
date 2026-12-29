<?php

use App\Enums\AccessCodeUseResult;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AccessCodeUse;
use App\Models\User;
use App\Models\Workplace;
use Inertia\Testing\AssertableInertia as Assert;

test('archived workplaces keep their details but cannot issue QR previews or downloads', function (UserRole $role) {
    $workplace = Workplace::factory()->create(['is_active' => false]);
    $viewer = User::factory()->create(['role' => $role, 'workplace_id' => $workplace->id]);

    $this->actingAs($viewer)->get(route('admin.workplaces.show', $workplace))->assertOk();
    $this->get(route('admin.workplaces.qr-preview', $workplace))->assertNotFound();
    foreach (['png', 'csv'] as $format) {
        $this->get(route('admin.workplaces.qr', [$workplace, $format]))->assertNotFound();
    }
    $this->assertDatabaseCount('access_codes', 0);
})->with([UserRole::ClusterHead, UserRole::HumanResources, UserRole::Admin]);

test('workplace QR can be downloaded as PNG and CSV and redeemed after temporary codes expire', function (UserRole $role) {
    $employee = employeeAt();
    $workplace = $employee->defaultWorkplace;
    $admin = User::factory()->create(['role' => $role, 'workplace_id' => $workplace->id]);
    $this->actingAs($admin)->get(route('admin.workplaces.show', $workplace))
        ->assertInertia(fn (Assert $page) => $page->component('admin/workplaces/Show')->where('workplace.name', $workplace->name)
            ->where('auth.clusterWorkplaceId', $role === UserRole::ClusterHead ? $workplace->id : null)
            ->where('details', null)->missing('workplace.latitude'));
    $this->put(route('admin.workplaces.update', $workplace), ['name' => 'Unauthorized'])->assertForbidden();
    $preview = $this->get(route('admin.workplaces.qr-preview', $workplace))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Content-Disposition', 'inline');
    $png = $this
        ->get(route('admin.workplaces.qr', ['workplace' => $workplace, 'format' => 'png']))
        ->assertDownload("workplace-{$workplace->id}-qr.png")
        ->assertHeader('Content-Type', 'image/png');
    expect($png->getContent())->toBe($preview->getContent())->toStartWith("\x89PNG\r\n\x1A\n");

    $code = AccessCode::sole();
    expect($code->expires_at)->toBeNull();

    $workplace->update(['name' => 'Updated workplace']);
    $this->travel(365)->days();
    $download = $this->actingAs(User::factory()->humanResources()->create())
        ->get(route('admin.workplaces.qr', ['workplace' => $workplace, 'format' => 'csv']))
        ->assertDownload("workplace-{$workplace->id}-qr.csv");
    expect($download->streamedContent())->toContain('Updated workplace', $code->qrPayload());

    $this->actingAs($employee->user)->postJson(route('attendance.access'), ['code' => $code->qrPayload()])
        ->assertOk()->assertJsonPath('workplace.id', $workplace->id);

    $otherWorkplace = Workplace::factory()->create();
    $this->actingAs($admin)->get(route('admin.workplaces.index'))
        ->assertInertia(fn (Assert $page) => $page->has('workplaces', 1)->where('workplaces.0.id', $workplace->id));
    $this->get(route('admin.workplaces.show', $otherWorkplace))->assertNotFound();
    $this->get(route('admin.workplaces.qr-preview', $otherWorkplace))->assertNotFound();
    $this->actingAs($admin)->get(route('admin.workplaces.qr', ['workplace' => $otherWorkplace, 'format' => 'png']))
        ->assertNotFound();
    $this->post(route('admin.access-codes.index'), ['workplace_id' => $otherWorkplace->id, 'valid_for_hours' => 12])
        ->assertMethodNotAllowed();
    $this->actingAs(User::factory()->create(['role' => UserRole::ProvincialDirector]))
        ->get(route('admin.workplaces.qr', ['workplace' => $workplace, 'format' => 'png']))
        ->assertForbidden();
    $this->get(route('admin.workplaces.qr-preview', $workplace))->assertForbidden();
})->with([UserRole::Admin, UserRole::ClusterHead]);

test('printed workplace QR links use the configured deployment URL', function () {
    config(['app.url' => 'https://attendance.example.test/dtr/']);
    $workplace = Workplace::factory()->create();
    $hr = User::factory()->humanResources()->create();
    $downloadPath = route('admin.workplaces.qr', ['workplace' => $workplace, 'format' => 'csv'], absolute: false);

    $download = $this->actingAs($hr)->get('http://backoffice.example.test'.$downloadPath);

    $download->assertDownload("workplace-{$workplace->id}-qr.csv");
    expect($download->streamedContent())
        ->toContain('https://attendance.example.test/dtr/attend?c='.AccessCode::sole()->token)
        ->not->toContain('backoffice.example.test');
});

test('a valid QR token unlocks attendance and is logged', function () {
    $employee = employeeAt();
    $accessCode = AccessCode::factory()->permanentFor($employee->defaultWorkplace)->create();

    $this->actingAs($employee->user)
        ->postJson(route('attendance.access'), ['code' => $accessCode->token])
        ->assertOk()
        ->assertJsonPath('workplace.id', $employee->default_workplace_id);

    expect(AccessCodeUse::sole())
        ->result->toBe(AccessCodeUseResult::Accepted)
        ->employee_id->toBe($employee->id);
    expect($accessCode->fresh()->use_count)->toBe(1);
});

test('the full QR URL and the lowercase short code are both accepted', function (string $format) {
    $employee = employeeAt();
    $accessCode = $format === 'url'
        ? AccessCode::factory()->permanentFor($employee->defaultWorkplace)->create()
        : AccessCode::factory()->issuedTo($employee)->create();

    $submitted = $format === 'url'
        ? route('attendance.scan', ['c' => $accessCode->token])
        : strtolower($accessCode->code);

    $this->actingAs($employee->user)
        ->postJson(route('attendance.access'), ['code' => $submitted])
        ->assertOk();
})->with(['url', 'short code']);

test('temporary access codes cannot be redeemed through a QR scan', function () {
    $employee = employeeAt();
    $accessCode = AccessCode::factory()->issuedTo($employee)->create();

    $this->actingAs($employee->user);
    foreach ([
        ['code' => $accessCode->token],
        ['code' => $accessCode->qrPayload()],
        ['code' => route('attendance.scan', ['c' => $accessCode->code])],
        ['code' => $accessCode->code, 'scanned' => true],
    ] as $attempt) {
        $this->postJson(route('attendance.access'), $attempt)->assertUnprocessable()->assertJsonValidationErrors('code');
    }
    expect($accessCode->fresh()->use_count)->toBe(0);

    $this->postJson(route('attendance.access'), ['code' => strtolower($accessCode->code), 'scanned' => false])
        ->assertOk()
        ->assertJsonPath('workplace.id', $accessCode->workplace_id);
});

test('unusable codes are rejected with a reason and the attempt is logged', function (string $state, AccessCodeUseResult $expected) {
    $employee = employeeAt();
    $accessCode = match ($state) {
        'expired' => AccessCode::factory()->issuedTo($employee)->expired()->create(),
        'revoked' => AccessCode::factory()->issuedTo($employee)->revoked()->create(),
        'inactive workplace' => AccessCode::factory()->issuedTo($employee)->create(),
    };
    if ($state === 'inactive workplace') {
        $employee->defaultWorkplace->update(['is_active' => false]);
    }

    $this->actingAs($employee->user)
        ->postJson(route('attendance.access'), ['code' => $accessCode->code])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code' => $expected->message()]);

    expect(AccessCodeUse::sole()->result)->toBe($expected);
})->with([
    ['expired', AccessCodeUseResult::Expired],
    ['revoked', AccessCodeUseResult::Revoked],
    ['inactive workplace', AccessCodeUseResult::WorkplaceInactive],
]);

test('an unknown code is rejected', function () {
    $employee = employeeAt();

    $this->actingAs($employee->user)
        ->postJson(route('attendance.access'), ['code' => 'NOT-A-REAL-CODE'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    expect(AccessCodeUse::sole())
        ->result->toBe(AccessCodeUseResult::Invalid)
        ->access_code_id->toBeNull();
});

test('a code expires after the default 12 hours', function () {
    $this->freezeTime();
    $admin = User::factory()->humanResources()->create();
    $workplace = Workplace::factory()->create();

    $employee = employeeAt($workplace);
    $ticket = AccessCodeRequest::factory()->for($employee)->create();
    $this->actingAs($admin)
        ->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])
        ->assertRedirect();

    $accessCode = AccessCode::sole();
    expect($accessCode->expires_at->toDateTimeString())->toBe(now()->addHours(12)->toDateTimeString());

    $this->travel(12)->hours();
    $this->travel(1)->second();

    $this->actingAs($employee->user)
        ->postJson(route('attendance.access'), ['code' => $accessCode->code])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code' => AccessCodeUseResult::Expired->message()]);
});

test('administrators can revoke a code', function () {
    $admin = User::factory()->humanResources()->create();
    $accessCode = AccessCode::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.access-codes.revoke', $accessCode))
        ->assertRedirect();

    expect($accessCode->fresh())
        ->revoked_at->not->toBeNull()
        ->revoked_by->toBe($admin->id);
});

test('employees cannot generate or revoke access codes', function () {
    $employee = employeeAt();
    $accessCode = AccessCode::factory()->create();

    $ticket = AccessCodeRequest::factory()->for($employee)->create();
    $this->actingAs($employee->user)
        ->post(route('admin.access-codes.review', $ticket), ['decision' => 'approve'])
        ->assertForbidden();

    $this->actingAs($employee->user)
        ->post(route('admin.access-codes.revoke', $accessCode))
        ->assertForbidden();

    expect(AccessCode::count())->toBe(1)
        ->and($accessCode->fresh()->revoked_at)->toBeNull();
});

test('administrators cannot redeem codes because they have no employee profile', function () {
    $admin = User::factory()->humanResources()->create();
    $accessCode = AccessCode::factory()->create();

    $this->actingAs($admin)
        ->postJson(route('attendance.access'), ['code' => $accessCode->token])
        ->assertForbidden();
});
