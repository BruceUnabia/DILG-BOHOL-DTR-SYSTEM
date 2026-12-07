<?php

use App\Enums\AccessCodeUseResult;
use App\Enums\UserRole;
use App\Models\AccessCode;
use App\Models\AccessCodeUse;
use App\Models\User;
use App\Models\Workplace;

test('workplace QR can be downloaded as PNG and CSV and redeemed after temporary codes expire', function () {
    $employee = employeeAt();
    $workplace = $employee->defaultWorkplace;
    $admin = User::factory()->admin()->create(['workplace_id' => $workplace->id]);
    $this->actingAs($admin)
        ->get(route('admin.workplaces.qr', ['workplace' => $workplace, 'format' => 'png']))
        ->assertDownload("workplace-{$workplace->id}-qr.png")
        ->assertHeader('Content-Type', 'image/png');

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
    $this->actingAs($admin)->get(route('admin.workplaces.qr', ['workplace' => $otherWorkplace, 'format' => 'png']))
        ->assertNotFound();
    $this->post(route('admin.access-codes.store'), ['workplace_id' => $otherWorkplace->id, 'valid_for_hours' => 12])
        ->assertNotFound();
    $this->actingAs(User::factory()->create(['role' => UserRole::ProvincialDirector]))
        ->get(route('admin.workplaces.qr', ['workplace' => $workplace, 'format' => 'png']))
        ->assertForbidden();
});

test('a valid QR token unlocks attendance and is logged', function () {
    $employee = employeeAt();
    $accessCode = AccessCode::factory()->create(['workplace_id' => $employee->default_workplace_id]);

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
    $accessCode = AccessCode::factory()->create(['workplace_id' => $employee->default_workplace_id]);

    $submitted = $format === 'url'
        ? route('attendance.scan', ['c' => $accessCode->token])
        : strtolower($accessCode->code);

    $this->actingAs($employee->user)
        ->postJson(route('attendance.access'), ['code' => $submitted])
        ->assertOk();
})->with(['url', 'short code']);

test('unusable codes are rejected with a reason and the attempt is logged', function (string $state, AccessCodeUseResult $expected) {
    $employee = employeeAt();
    $accessCode = match ($state) {
        'expired' => AccessCode::factory()->expired()->create(),
        'revoked' => AccessCode::factory()->revoked()->create(),
        'inactive workplace' => AccessCode::factory()->for(Workplace::factory()->inactive())->create(),
    };

    $this->actingAs($employee->user)
        ->postJson(route('attendance.access'), ['code' => $accessCode->token])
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

    $this->actingAs($admin)
        ->post(route('admin.access-codes.store'), ['workplace_id' => $workplace->id, 'valid_for_hours' => 12])
        ->assertRedirect();

    $accessCode = AccessCode::sole();
    expect($accessCode->expires_at->toDateTimeString())->toBe(now()->addHours(12)->toDateTimeString());

    $employee = employeeAt($workplace);
    $this->travel(12)->hours();
    $this->travel(1)->second();

    $this->actingAs($employee->user)
        ->postJson(route('attendance.access'), ['code' => $accessCode->token])
        ->assertUnprocessable();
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

    $this->actingAs($employee->user)
        ->post(route('admin.access-codes.store'), ['workplace_id' => $accessCode->workplace_id, 'valid_for_hours' => 12])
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
