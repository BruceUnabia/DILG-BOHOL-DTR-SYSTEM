<?php

use App\Enums\PhotoUploadStatus;
use App\Enums\UserRole;
use App\Jobs\UploadAttendancePhotoToDrive;
use App\Models\AttendancePhoto;
use App\Models\AttendanceRecord;
use App\Models\GoogleDriveConnection;
use App\Models\User;
use App\Services\GoogleDrive\DriveClient;
use App\Services\GoogleDrive\DriveException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    config(['inertia.ssr.enabled' => false]);
    config(['services.google_drive' => [
        'client_id' => 'test-client', 'client_secret' => 'test-secret',
        'redirect_uri' => route('admin.google-drive.callback'), 'account_email' => 'hr@example.test',
        'cleanup' => false,
    ]]);
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(8, 0));
    $this->actingAs(User::factory()->humanResources()->create());
});

function archiveCapture(): AttendancePhoto
{
    $employee = employeeAt();
    $record = AttendanceRecord::factory()->for($employee)->create(['workplace_id' => $employee->default_workplace_id]);
    $photo = AttendancePhoto::factory()->for($record, 'attendanceRecord')->create([
        'storage_path' => 'attendance-captures/'.$record->id.'.jpg',
        'file_size' => strlen('watermarked'), 'sha256' => hash('sha256', 'watermarked'),
    ]);
    Storage::disk('local')->put($photo->storage_path, 'watermarked');

    return $photo;
}

function archiveAccount(): GoogleDriveConnection
{
    $account = new GoogleDriveConnection;
    $account->forceFill([
        'google_account_id' => 'owner', 'account_email' => 'hr@example.test', 'refresh_token' => 'private',
        'connected_at' => now(), 'tested_at' => now(), 'root_folder_id' => 'archive',
    ])->save();

    return $account;
}

function simulateArchive(): stdClass
{
    $drive = (object) ['bytes' => 'watermarked', 'upload' => 200, 'shared' => false, 'probe' => '', 'owner' => 'owner', 'token' => 200, 'download' => null];
    Http::fake(function (Request $request) use ($drive) {
        $url = $request->url();
        $path = parse_url($url, PHP_URL_PATH);
        $id = basename($path);
        $private = ['shared' => $drive->shared, 'ownedByMe' => true, 'trashed' => false];
        if ($id === 'token') {
            return Http::response(['access_token' => 'access', 'scope' => DriveClient::SCOPE, 'refresh_token' => 'private'], $drive->token);
        }
        if ($id === 'about') {
            return Http::response(['user' => ['emailAddress' => 'hr@example.test', 'permissionId' => $drive->owner], 'storageQuota' => ['usage' => '40', 'limit' => '100']]);
        }
        if ($id === 'generateIds') {
            return Http::response(['ids' => ['reserved']]);
        }
        if (str_contains($path, '/upload/')) {
            if (preg_match('/Content-Type: text\/plain\r\n\r\n(\w+)/', $request->body(), $matches)) {
                $drive->probe = $matches[1];
            }

            return Http::response(['id' => 'reserved'], $drive->upload);
        }
        if ($id === 'files') {
            return $request->method() === 'GET' ? Http::response(['files' => []]) : Http::response(['id' => $request['name'], ...$private]);
        }
        if ($request->method() === 'DELETE') {
            return Http::response('', 204);
        }
        if (str_contains($url, 'alt=media')) {
            return Http::response($drive->probe ?: ($drive->download ?? $drive->bytes));
        }
        if ($id === 'reserved') {
            return Http::response(['id' => $id, 'mimeType' => 'image/jpeg', 'size' => '11', 'parents' => ['EMP-001'],
                'capabilities' => ['canDownload' => true], 'sha256Checksum' => hash('sha256', $drive->bytes), ...$private]);
        }

        return Http::response(['id' => $id, 'mimeType' => 'application/vnd.google-apps.folder', ...$private,
            'parents' => [match ($id) {
                '2026' => 'archive', '12-December' => '2026', 'EMP-001' => '12-December', default => 'root'
            }]]);
    });

    return $drive;
}

test('only HR can authorize the department account with a single-use state and private folder test', function () {
    Queue::fake();
    $drive = simulateArchive();
    $callback = route('admin.google-drive.callback');
    $this->get($callback.'?code=fake&state=bogus')->assertRedirect(route('admin.google-drive.index'));
    Http::assertNothingSent();
    $connect = $this->get(route('admin.google-drive.connect'))->assertRedirect();
    parse_str(parse_url($connect->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['scope'])->toBe(DriveClient::SCOPE)->and($query['access_type'])->toBe('offline');
    $callback .= '?code=example&state='.$query['state'];
    $this->get($callback)->assertRedirect();
    $this->get($callback)->assertRedirect();
    Http::assertSentCount(2);
    $account = GoogleDriveConnection::sole();
    expect($account->getRawOriginal('refresh_token'))->not->toBe('private')->and($account->ready())->toBeFalse();
    $this->post(route('admin.google-drive.transfer'), ['trigger' => 'manual'])->assertRedirect();
    Queue::assertNothingPushed();
    $this->post(route('admin.google-drive.test'))->assertRedirect();
    expect($account->refresh()->ready())->toBeTrue()->and($account->quota_limit)->toBe(100)
        ->and($drive->probe)->not->toBeEmpty();
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/reserved'));
    $this->get(route('admin.google-drive.index'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/GoogleDrive')->where('ready', true)->missing('account.quota_limit')->missing('account.tested_at')
        ->missing('account.refresh_token')->missing('account.root_folder_id'));
    $drive->shared = true;
    $this->post(route('admin.google-drive.test'))->assertRedirect();
    expect($account->refresh()->ready())->toBeFalse();

    $this->actingAs(User::factory()->create(['role' => UserRole::ProvincialDirector]));
    $this->get(route('admin.google-drive.index'))->assertForbidden();
    $this->post(route('admin.google-drive.transfer'), ['trigger' => 'manual'])->assertForbidden();
});

test('manual transfers include every workplace and keep queued photos under not transferred', function () {
    Queue::fake();
    archiveAccount();
    $first = archiveCapture();
    $second = archiveCapture();
    $this->get(route('admin.google-drive.index'))->assertInertia(fn (Assert $page) => $page->where('waitingCount', 2));
    $transfer = route('admin.google-drive.transfer');
    $this->post($transfer, ['trigger' => 'manual', 'employee_id' => $first->employee_id, 'workplace_id' => $first->attendanceRecord->workplace_id])
        ->assertSessionHasErrors(['employee_id', 'workplace_id']);
    Queue::assertNothingPushed();
    $this->post($transfer, ['trigger' => 'manual'])->assertRedirect();
    Queue::assertPushed(UploadAttendancePhotoToDrive::class, 2);
    expect($second->refresh()->upload_status)->toBe(PhotoUploadStatus::Uploading);
    $this->get(route('admin.google-drive.index'))->assertInertia(fn (Assert $page) => $page
        ->missing('employees')->missing('workplaces')->missing('history')->has('stats', 3)
        ->where('stats.notTransferred', 2)->where('stats.failed', 0)->where('stats.transferred', 0)
        ->where('transferring', true)->where('canTransfer', false)->where('waitingCount', 0));
});

test('a date-filtered pilot verifies before scheduling, retains seven days and serves Drive through authorized records', function () {
    Queue::fake();
    $account = archiveAccount();
    $drive = simulateArchive();
    $photo = archiveCapture();
    $other = archiveCapture();
    $other->attendanceRecord->forceFill(['recorded_at' => now()->subDay()])->save();
    AttendancePhoto::factory()->create();
    $this->artisan('photos:transfer-to-drive --scheduled')->assertSuccessful();
    Queue::assertNothingPushed();
    $transfer = route('admin.google-drive.transfer');
    $this->post($transfer, ['trigger' => 'filtered'])->assertSessionHasErrors('date_from');
    $filter = ['trigger' => 'filtered', 'date_from' => '2026-12-01', 'date_to' => '2026-12-01'];
    $this->post($transfer, $filter)->assertRedirect();
    $this->post($transfer, $filter)->assertRedirect();
    Queue::assertPushedOn('drive', UploadAttendancePhotoToDrive::class);
    Queue::assertPushed(UploadAttendancePhotoToDrive::class, 1);
    $job = Queue::pushed(UploadAttendancePhotoToDrive::class)->first();
    app()->call([$job, 'handle']);
    expect($photo->refresh()->isUploaded())->toBeTrue()
        ->and($photo->drive_folder_path)->toBe('DTR_Verification_Photos/2026/12-December/EMP-001')
        ->and($other->refresh()->upload_status)->toBe(PhotoUploadStatus::AwaitingUpload);
    Http::assertSent(fn (Request $request) => str_starts_with($request->header('Content-Type')[0] ?? '', 'multipart/related; boundary=')
        && str_contains($request->body(), '2026-12-01_0800_TIME-IN_DTR-')
        && str_contains($request->body(), 'watermarked'));
    $this->assertDatabaseHas('photo_transfer_items', ['status' => 'uploaded', 'bytes' => 11]);
    $this->get(route('admin.google-drive.index'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.transferred', 1)->where('stats.notTransferred', 1)->where('stats.failed', 0));
    $this->post(route('admin.google-drive.activate'))->assertRedirect();
    expect($account->refresh()->enabled_at)->not->toBeNull();
    $this->artisan('photos:transfer-to-drive --scheduled')->assertSuccessful();
    Queue::assertPushed(UploadAttendancePhotoToDrive::class, 2);
    $this->travel(6)->days();
    config(['services.google_drive.cleanup' => true]);
    $this->artisan('photos:maintain-drive')->assertSuccessful();
    Storage::disk('local')->assertExists($photo->storage_path);
    $this->travel(1)->days();
    config(['services.google_drive.cleanup' => false]);
    $this->artisan('photos:maintain-drive')->assertSuccessful();
    Storage::disk('local')->assertExists($photo->storage_path);
    config(['services.google_drive.cleanup' => true]);
    $drive->download = 'wrong';
    $this->artisan('photos:maintain-drive')->assertFailed();
    Storage::disk('local')->assertExists($photo->storage_path);
    expect($photo->refresh()->local_deleted_at)->toBeNull();
    $drive->download = null;
    $this->artisan('photos:maintain-drive')->assertSuccessful();
    Storage::disk('local')->assertMissing($photo->storage_path);
    Storage::disk('local')->assertExists($other->storage_path);
    $url = route('admin.attendance.photo', $photo->attendance_record_id);
    expect($this->get($url)->assertOk()->streamedContent())->toBe('watermarked');
    $this->get(route('admin.attendance.index', ['photo_status' => 'drive']))->assertInertia(fn (Assert $page) => $page
        ->has('records.data', 1)->where('records.data.0.photo_location', 'Drive')->missing('records.data.0.drive_file_id'));
    $report = route('admin.daily-time-record.index', ['employee_id' => $photo->employee_id]);
    $this->actingAs(User::factory()->create(['role' => UserRole::ProvincialDirector]));
    expect($this->get($url)->assertOk()->streamedContent())->toBe('watermarked');
    $this->get($report)->assertInertia(fn (Assert $page) => $page->where('reports.data.0.rows.0.evidence.0.photo', 'Drive'));
    $drive->bytes = 'wrong';
    $this->get($url)->assertStatus(503);
    $this->actingAs(User::factory()->admin()->create(['workplace_id' => $photo->attendanceRecord->workplace_id]));
    $this->get($url)->assertForbidden();
    $this->get($report)->assertInertia(fn (Assert $page) => $page->missing('reports.data.0.rows.0.evidence'));
    $this->actingAs($photo->employee->user)->get($url)->assertForbidden();
});

test('interrupted uploads reuse the reserved file ID and reject invalid bytes before retry', function () {
    Queue::fake();
    archiveAccount();
    $drive = simulateArchive();
    $photo = archiveCapture();
    $this->artisan('photos:transfer-to-drive')->assertSuccessful();
    $job = Queue::pushed(UploadAttendancePhotoToDrive::class)->first();
    $drive->upload = 503;
    expect(fn () => app()->call([$job, 'handle']))->toThrow(DriveException::class);
    expect($photo->refresh()->drive_file_id)->toBe('reserved');
    $drive->upload = 409;
    $drive->bytes = 'wrong';
    app()->call([$job, 'handle']);
    expect($photo->refresh()->upload_status)->toBe(PhotoUploadStatus::Failed)->and($photo->verified_at)->toBeNull();
    Storage::disk('local')->assertExists($photo->storage_path);
    $this->get(route('admin.google-drive.index'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.failed', 1)->where('stats.notTransferred', 0)->where('stats.transferred', 0));
    $drive->bytes = 'watermarked';
    $this->artisan('photos:transfer-to-drive --retry')->assertSuccessful();
    app()->call([Queue::pushed(UploadAttendancePhotoToDrive::class)->last(), 'handle']);
    expect($photo->refresh()->isUploaded())->toBeTrue();
    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), 'generateIds')))->toHaveCount(1);
});

test('the database worker processes a queued transfer without exposing credentials in the job', function () {
    config(['queue.connections.database.connection' => config('database.default')]);
    archiveAccount();
    $photo = archiveCapture();
    simulateArchive();
    $this->artisan('photos:transfer-to-drive')->assertSuccessful();
    $payload = DB::table('jobs')->where('queue', 'drive')->sole()->payload;
    expect($payload)->not->toContain('test-secret', 'watermarked', 'refresh_token');
    $this->artisan('queue:work database --queue=drive --once --no-interaction')->assertSuccessful();
    expect($photo->refresh()->isUploaded())->toBeTrue();
    $this->assertDatabaseCount('jobs', 0);
});

test('a different Drive owner cannot take over a connected archive', function () {
    $account = archiveAccount();
    $drive = simulateArchive();
    $drive->owner = 'different-owner';
    $connect = $this->get(route('admin.google-drive.connect'))->assertRedirect();
    parse_str(parse_url($connect->headers->get('Location'), PHP_URL_QUERY), $query);
    $this->get(route('admin.google-drive.callback', ['code' => 'example', 'state' => $query['state']]))->assertRedirect();
    expect(GoogleDriveConnection::sole()->google_account_id)->toBe('owner')
        ->and($account->refresh()->ready())->toBeTrue();
    $this->artisan('photos:maintain-drive')->assertFailed();
    expect($account->refresh()->ready())->toBeFalse();
});

test('expired credentials pause transfers while local photos stay accessible', function () {
    Queue::fake();
    $account = archiveAccount();
    $photo = archiveCapture();
    $drive = simulateArchive();
    $drive->token = 400;
    $this->artisan('photos:maintain-drive')->assertFailed();
    expect($account->refresh()->ready())->toBeFalse();
    $this->artisan('photos:transfer-to-drive')->assertFailed();
    Queue::assertNothingPushed();
    expect($this->get(route('admin.attendance.photo', $photo->attendance_record_id))->assertOk()->streamedContent())->toBe('watermarked');
});
