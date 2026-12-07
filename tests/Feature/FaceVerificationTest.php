<?php

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'dtr.face_verification.required' => true,
        'dtr.face_verification.url' => 'https://faces.example.test',
        'dtr.face_verification.token' => 'test-token',
    ]);
    Http::preventStrayRequests();
});

test('HR can enroll a face reference and the stored template is encrypted', function () {
    $employee = employeeAt();
    Http::fake(['faces.example.test/enroll' => Http::response(['template' => 'reference-template'])]);
    $url = route('admin.employees.face-enrollment.store', $employee);

    $this->actingAs(User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]))
        ->post($url, ['face_capture' => fakeSelfie()])
        ->assertForbidden();

    $this->actingAs(User::factory()->humanResources()->create())
        ->post($url, ['face_capture' => fakeSelfie()])
        ->assertRedirect();

    expect($employee->fresh()->face_template)->toBe('reference-template')
        ->and(DB::table('employees')->where('id', $employee->id)->value('face_template'))->not->toBe('reference-template')
        ->and($employee->fresh()->toArray())->not->toHaveKey('face_template');
});

test('time-in and time-out require a matching live face before either punch is saved', function () {
    $employee = employeeAt();
    $employee->forceFill(['face_template' => 'reference-template'])->save();

    Http::fake(['faces.example.test/verify' => Http::sequence()
        ->push(['matched' => true, 'live' => false])
        ->push(['matched' => true, 'live' => true])
        ->push(['matched' => false, 'live' => true])
        ->push(['matched' => true, 'live' => true])]);

    scanWorkplaceCode($this, $employee);

    $url = route('attendance.store');
    $location = insideLocation($employee->defaultWorkplace);
    $this->post($url, [...$location, 'type' => 'time_in'], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('face_capture');

    $this->post($url, [...$location, 'type' => 'time_in', 'face_capture' => fakeSelfie(), 'face_followup' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('face_capture');
    expect(AttendanceRecord::count())->toBe(0);

    $this->post($url, [...$location, 'type' => 'time_in', 'face_capture' => fakeSelfie(), 'face_followup' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertCreated();
    expect(AttendanceRecord::sole()->face_verified_at)->not->toBeNull();

    scanWorkplaceCode($this, $employee);
    $this->post($url, [...$location, 'type' => 'time_out', 'face_capture' => fakeSelfie(), 'face_followup' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('face_capture');
    expect(AttendanceRecord::count())->toBe(1);

    $this->post($url, [...$location, 'type' => 'time_out', 'face_capture' => fakeSelfie(), 'face_followup' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertCreated();
    expect(AttendanceRecord::whereNotNull('face_verified_at')->count())->toBe(2);

    $this->travel(2)->minutes();
    $timeOut = AttendanceRecord::where('type', 'time_out')->sole();
    $this->post(route('attendance.photo.store', $timeOut), ['photo' => fakeSelfie()], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');
});
