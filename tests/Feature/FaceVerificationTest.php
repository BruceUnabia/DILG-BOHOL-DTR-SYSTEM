<?php

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('historical face references stay encrypted and HR can no longer enroll a reference', function () {
    $employee = employeeAt();
    $employee->forceFill(['face_template' => 'reference-template'])->save();

    $this->actingAs(User::factory()->humanResources()->create())
        ->post('/admin/employees/'.$employee->id.'/face-enrollment', ['face_capture' => fakeSelfie()])
        ->assertNotFound();

    expect($employee->fresh()->face_template)->toBe('reference-template')
        ->and(DB::table('employees')->where('id', $employee->id)->value('face_template'))->not->toBe('reference-template')
        ->and($employee->fresh()->toArray())->not->toHaveKey('face_template');
});

test('time-in and time-out use one photo each without face verification', function () {
    Storage::fake('local');
    Http::fake();
    $employee = employeeAt();
    $url = route('attendance.store');
    $location = insideLocation($employee->defaultWorkplace);

    foreach (['time_in', 'time_out'] as $type) {
        scanWorkplaceCode($this, $employee);
        $this->post($url, [...$location, 'type' => $type, 'photo' => fakeSelfie(320, 320)], ['Accept' => 'application/json'])
            ->assertCreated();
    }

    $this->assertDatabaseCount('attendance_photos', 2);
    expect(AttendanceRecord::whereNotNull('face_verified_at')->count())->toBe(0);
    Http::assertNothingSent();

    $timeOut = AttendanceRecord::where('type', 'time_out')->sole();
    $this->postJson('/attendance/'.$timeOut->id.'/photo')->assertNotFound();
});
