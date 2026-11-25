<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PhotoUploadStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendancePhoto;
use App\Models\AuditLog;
use App\Models\GoogleDriveFolder;
use App\Services\GoogleDrive\DriveApi;
use App\Services\GoogleDrive\DriveFolderResolver;
use App\Services\GoogleDrive\GoogleDriveConnector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class GoogleDriveController extends Controller
{
    private const STATE_SESSION_KEY = 'google_drive.oauth_state';

    public function show(GoogleDriveConnector $connector): Response
    {
        $connection = $connector->connection();
        $lastUpload = AttendancePhoto::query()->where('upload_status', PhotoUploadStatus::Uploaded)->latest('uploaded_at')->first();

        return Inertia::render('admin/GoogleDrive', [
            'configured' => $connector->isConfigured(),
            'connected' => $connector->isConnected(),
            'usesEnvRefreshToken' => filled(config('services.google_drive.refresh_token')),
            'connection' => $connection ? [
                'account_email' => $connection->account_email,
                'connected_at' => $connection->connected_at->toIso8601String(),
                'scopes' => $connection->scopes,
            ] : null,
            'rootFolderId' => config('services.google_drive.root_folder_id') ?: $connection?->root_folder_id,
            'rootFolderName' => config('services.google_drive.root_folder_name'),
            'redirectUri' => config('services.google_drive.redirect_uri'),
            'knownFolders' => GoogleDriveFolder::query()->count(),
            'lastUpload' => $lastUpload ? [
                'processed_filename' => $lastUpload->processed_filename,
                'drive_file_id' => $lastUpload->drive_file_id,
                'drive_folder_path' => $lastUpload->drive_folder_path,
                'uploaded_at' => $lastUpload->uploaded_at?->toIso8601String(),
            ] : null,
        ]);
    }

    /**
     * Send the administrator to Google's consent screen.
     */
    public function connect(Request $request, GoogleDriveConnector $connector): HttpResponse
    {
        $state = Str::random(40);
        $request->session()->put(self::STATE_SESSION_KEY, $state);

        return Inertia::location($connector->authorizationUrl($state));
    }

    /**
     * Google redirects back here with an authorization code.
     */
    public function callback(Request $request, GoogleDriveConnector $connector): RedirectResponse
    {
        $expectedState = $request->session()->pull(self::STATE_SESSION_KEY);

        if (! is_string($expectedState) || ! hash_equals($expectedState, (string) $request->query('state'))) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Google Drive connection failed: invalid state. Please try again.')]);

            return to_route('admin.google-drive.show');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Google Drive access was not granted.')]);

            return to_route('admin.google-drive.show');
        }

        try {
            $connection = $connector->connect((string) $request->query('code'), $request->user());
        } catch (Throwable $exception) {
            Log::error('Google Drive OAuth callback failed.', ['error' => $exception->getMessage()]);
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return to_route('admin.google-drive.show');
        }

        AuditLog::record('google_drive.connected', $connection, null, ['account_email' => $connection->account_email]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Google Drive connected as :email.', ['email' => $connection->account_email])]);

        return to_route('admin.google-drive.show');
    }

    public function disconnect(GoogleDriveConnector $connector): RedirectResponse
    {
        $email = $connector->connection()?->account_email;
        $connector->disconnect();

        AuditLog::record('google_drive.disconnected', null, ['account_email' => $email]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Google Drive disconnected.')]);

        return to_route('admin.google-drive.show');
    }

    /**
     * Call the live API: identify the account and make sure the root folder exists.
     */
    public function test(DriveApi $drive, DriveFolderResolver $folders): RedirectResponse
    {
        try {
            $email = $drive->accountEmail();
            $rootFolderId = $folders->rootFolderId();
        } catch (Throwable $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Drive test failed: :error', ['error' => $exception->getMessage()])]);

            return to_route('admin.google-drive.show');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Drive API OK. Account :email, root folder :id.', ['email' => $email, 'id' => $rootFolderId])]);

        return to_route('admin.google-drive.show');
    }
}
