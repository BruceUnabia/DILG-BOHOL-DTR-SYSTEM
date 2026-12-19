<?php

use App\Enums\RequestStatus;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use App\Models\Workplace;
use Inertia\Testing\AssertableInertia as Assert;

test('HR can reuse an existing account deliberately or create a unique internal login', function () {
    $hr = User::factory()->humanResources()->create();
    $existing = User::factory()->admin()->create(['email' => 'existing@example.test', 'is_active' => false]);
    $payload = [
        'email' => 'EXISTING@example.test',
        'full_name' => 'New Employee',
        'employee_code' => 'TEMP-1',
        'password' => 'temporary-password',
    ];
    $this->actingAs($hr)->from(route('admin.employees.create'))
        ->post(route('admin.employees.store'), $payload)->assertSessionHasErrors('email');
    $this->get(route('admin.employees.create'))->assertInertia(fn (Assert $page) => $page
        ->where('matchingAccount.id', $existing->id)->where('matchingAccount.can_reactivate', true));
    $this->post(route('admin.employees.reactivate', $existing))->assertRedirect(route('admin.employees.index'));
    expect($existing->fresh()->is_active)->toBeTrue();

    $this->post(route('admin.employees.store'), [...$payload, 'email' => null])->assertRedirect(route('admin.employees.index'));
    $created = User::query()->where('name', 'New Employee')->sole();
    expect($created->email)->toEndWith('@accounts.invalid')->not->toBe($existing->email);
    $this->assertCredentials(['email' => $created->email, 'password' => 'temporary-password']);
});

test('new workplaces always open and accuracy is derived from one distance', function () {
    $hr = User::factory()->humanResources()->create();
    $payload = [
        'name' => 'New site', 'latitude' => 14, 'longitude' => 120, 'geofence_radius_meters' => 60,
        'max_gps_accuracy_meters' => 200, 'is_active' => false,
    ];
    $this->actingAs($hr)->post(route('admin.workplaces.store'), $payload)->assertRedirect();
    $workplace = Workplace::query()->where('name', 'New site')->sole();
    expect($workplace->is_active)->toBeTrue()->and($workplace->max_gps_accuracy_meters)->toBe(30);

    $this->put(route('admin.workplaces.update', $workplace), [...$payload, 'geofence_radius_meters' => 151])->assertSessionHasErrors('geofence_radius_meters');
    $this->put(route('admin.workplaces.update', $workplace), [...$payload, 'geofence_radius_meters' => 150])->assertRedirect();
    expect($workplace->fresh()->is_active)->toBeFalse()->and($workplace->fresh()->max_gps_accuracy_meters)->toBe(50);
});

test('HR can return an endorsement with a reason and office can re-endorse it', function (string $kind) {
    $employee = employeeAt();
    $hr = User::factory()->humanResources()->create();
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $model = $kind === 'corrections' ? CorrectionRequest::factory() : OutsideWorkRecord::factory();
    $record = $model->create(['employee_id' => $employee->id]);
    $route = route("admin.{$kind}.review", $record);
    $this->actingAs($admin)->post($route, ['decision' => 'return', 'notes' => 'Bad attempt'])->assertSessionHasErrors('decision');
    $this->post($route, ['decision' => 'approve', 'notes' => 'First endorsement'])->assertRedirect();
    $this->actingAs($hr)->post($route, ['decision' => 'return'])->assertSessionHasErrors('notes');
    $this->post($route, ['decision' => 'return', 'notes' => 'Confirm the date'])->assertRedirect();
    expect($record->fresh()->status)->toBe(RequestStatus::Returned)
        ->and($record->fresh()->endorsement_notes)->toBe('First endorsement')
        ->and($record->fresh()->review_notes)->toBe('Confirm the date');

    $returned = AuditLog::query()->where('action', 'like', '%.returned')->sole();
    expect($returned->old_values['endorsement_notes'])->toBe('First endorsement');
    $this->actingAs($admin)->post($route, ['decision' => 'approve', 'notes' => 'Date confirmed'])->assertRedirect();
    expect($record->fresh()->status)->toBe(RequestStatus::Endorsed);

    $this->actingAs($hr)->get(route('admin.audit-logs.index', ['actor_role' => 'admin']))->assertInertia(fn (Assert $page) => $page
        ->where('filters.actor_role', 'admin')->has('logs.data', 2));
    $this->get(route('admin.audit-logs.index', ['actor_role' => 'all', 'workplace_id' => $employee->default_workplace_id]))
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 3));
})->with(['corrections', 'outside-work']);
