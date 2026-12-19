<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TransferPhotosRequest;
use App\Models\AttendancePhoto;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\GoogleDriveConnection;
use App\Models\Workplace;
use App\Services\GoogleDrive\DriveArchive;
use App\Services\GoogleDrive\DriveAuthorization;
use App\Services\GoogleDrive\DriveException;
use App\Services\GoogleDrive\PhotoTransfers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class GoogleDriveController extends Controller
{
    public function __construct(private DriveAuthorization $authorization) {}

    public function index(): Response
    {
        $account = GoogleDriveConnection::department();
        $captures = AttendancePhoto::query()->captures();
        $stats = (clone $captures)->toBase()->selectRaw("
            COUNT(*) AS total,
            COUNT(CASE WHEN upload_status = 'awaiting_upload' THEN 1 END) AS pending,
            COUNT(CASE WHEN upload_status = 'uploading' THEN 1 END) AS queued,
            COUNT(CASE WHEN upload_status = 'failed' THEN 1 END) AS failed,
            COUNT(CASE WHEN verified_at IS NOT NULL AND local_deleted_at IS NULL THEN 1 END) AS recovery,
            COUNT(local_deleted_at) AS archived,
            COUNT(CASE WHEN remote_status IN ('missing','local_missing','mismatch','inaccessible') THEN 1 END) AS issues,
            COALESCE(SUM(CASE WHEN local_deleted_at IS NULL THEN file_size ELSE 0 END),0) AS local_bytes
        ")->first();
        $items = DB::table('photo_transfer_items')->selectRaw("
            batch_id, COUNT(*) as total, SUM(bytes) as bytes,
            COUNT(CASE WHEN status = 'uploaded' THEN 1 END) AS uploaded,
            COUNT(CASE WHEN status = 'failed' THEN 1 END) AS failed
        ")->groupBy('batch_id');
        $history = DB::table('photo_transfer_batches as b')
            ->leftJoinSub($items, 'counts', 'counts.batch_id', '=', 'b.id')
            ->leftJoin('users', 'users.id', '=', 'b.initiated_by')
            ->select('b.id', 'b.trigger_type', 'b.started_at', 'b.finished_at', 'users.name', 'counts.total', 'counts.bytes', 'counts.uploaded', 'counts.failed')
            ->orderByDesc('b.id')->paginate(10);
        $disk = is_dir(storage_path('app/private')) ? storage_path('app/private') : storage_path();
        $manila = now('Asia/Manila');
        $nextTransfer = $manila->isSunday() && $manila->hour < 1
            ? $manila->copy()->setTime(1, 0)
            : $manila->copy()->next('Sunday')->setTime(1, 0);

        return Inertia::render('admin/GoogleDrive', [
            'configured' => $this->authorization->configured(),
            'account' => $account?->only(['account_email', 'tested_at', 'enabled_at', 'paused_at', 'last_error', 'quota_used', 'quota_limit', 'quota_checked_at']),
            'ready' => $account?->ready() ?? false,
            'nextTransfer' => $account?->ready() && $account->enabled_at ? $nextTransfer->toIso8601String() : null,
            'cleanup' => (bool) config('services.google_drive.cleanup'),
            'root' => DriveAuthorization::ROOT,
            'stats' => $stats,
            'disk' => ['free' => disk_free_space($disk) ?: 0, 'total' => disk_total_space($disk) ?: 0],
            'legacy' => AttendancePhoto::count() - $stats->total,
            'stalled' => DB::table('photo_transfer_items')->where('status', 'queued')->where('updated_at', '<', now()->subHour())->exists(),
            'history' => $history,
            'failures' => (clone $captures)->whereNotNull('drive_connection_id')->where('upload_status', 'failed')->latest('updated_at')->limit(5)->get()
                ->map(fn (AttendancePhoto $photo) => ['record' => $photo->attendance_record_id, 'reason' => $photo->last_upload_error]),
            'employees' => fn () => Employee::query()->orderBy('full_name')->get(['id', 'full_name', 'employee_code']),
            'workplaces' => fn () => Workplace::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        if (! $this->authorization->configured()) {
            return $this->result('Configure Google credentials and a secure callback first.', false);
        }
        $state = Str::random(64);
        $request->session()->put('drive.oauth', ['state' => $state, 'user' => $request->user()->id, 'expires' => time() + 600]);

        return redirect()->away($this->authorization->url($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $pending = $request->session()->pull('drive.oauth');
        if (! $pending || $pending['user'] !== $request->user()->id || $pending['expires'] < time()
            || ! hash_equals($pending['state'], (string) $request->string('state'))
            || ! $request->filled('code') || ! $this->authorization->configured()) {
            return $this->result('Sign-in cancelled or expired. Start again from Google Drive settings.', false);
        }

        try {
            $this->authorization->connect((string) $request->string('code'), $request->user());

            return $this->result('Department account connected. Test access before transferring photos.');
        } catch (DriveException $error) {
            return $this->result($error->getMessage(), false);
        }
    }

    public function test(): RedirectResponse
    {
        return $this->configure(function (GoogleDriveConnection $account): string {
            $this->authorization->test($account);

            return 'Private folder, upload and recovery checks passed.';
        });
    }

    public function activate(DriveArchive $archive): RedirectResponse
    {
        return $this->configure(function (GoogleDriveConnection $account) use ($archive): string {
            $archive->verifyPilot($account);
            $account->forceFill(['enabled_at' => now()])->save();
            AuditLog::record('drive.activated', $account);

            return 'Photo recovery verified. Weekly transfers enabled.';
        });
    }

    public function pause(): RedirectResponse
    {
        return $this->configure(function (GoogleDriveConnection $account): string {
            $account->forceFill(['paused_at' => now(), 'enabled_at' => null])->save();
            AuditLog::record('drive.paused', $account);

            return 'Transfers and cleanup paused. Test the connection to resume.';
        });
    }

    /** @param callable(GoogleDriveConnection):string $action */
    private function configure(callable $action): RedirectResponse
    {
        return Cache::lock('drive:configuration', 180)->block(5, function () use ($action): RedirectResponse {
            $account = GoogleDriveConnection::department();
            if (! $account) {
                return $this->result('Connect the department account first.', false);
            }
            try {
                return $this->result($action($account));
            } catch (DriveException $error) {
                $account->forceFill(['paused_at' => now(), 'enabled_at' => null, 'last_error' => $error->getMessage()])->save();
                AuditLog::record('drive.check_failed', $account, newValues: ['reason' => $error->reason]);

                return $this->result($error->getMessage(), false);
            }
        });
    }

    public function transfer(TransferPhotosRequest $request, PhotoTransfers $transfers): RedirectResponse
    {
        try {
            $count = $transfers->start($request->validated('trigger'), $request->user(), $request->safe()->except('trigger'));

            return $this->result($count ? "Queued $count attendance photos." : 'No eligible photos matched.');
        } catch (DriveException $error) {
            return $this->result($error->getMessage(), false);
        }
    }

    private function result(string $message, bool $success = true): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $success ? 'success' : 'error', 'message' => $message]);

        return to_route('admin.google-drive.index')->header('Referrer-Policy', 'no-referrer');
    }
}
