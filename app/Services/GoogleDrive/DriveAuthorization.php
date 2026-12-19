<?php

namespace App\Services\GoogleDrive;

use App\Models\AuditLog;
use App\Models\GoogleDriveConnection;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class DriveAuthorization
{
    public const ROOT = 'DTR_Verification_Photos';

    public function __construct(private DriveClient $client) {}

    public function configured(): bool
    {
        return filled(config('services.google_drive.client_id')) && filled(config('services.google_drive.client_secret'))
            && filled(config('services.google_drive.redirect_uri'))
            && (app()->environment('local', 'testing') || str_starts_with(config()->string('services.google_drive.redirect_uri'), 'https://'));
    }

    public function url(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google_drive.client_id'),
            'redirect_uri' => config('services.google_drive.redirect_uri'),
            'response_type' => 'code',
            'access_type' => 'offline',
            'scope' => DriveClient::SCOPE,
            'prompt' => 'consent select_account',
            'state' => $state,
            'login_hint' => config('services.google_drive.account_email'),
        ]);
    }

    public function connect(string $code, User $actor): void
    {
        $token = $this->client->token([
            'code' => $code, 'grant_type' => 'authorization_code',
            'redirect_uri' => config()->string('services.google_drive.redirect_uri'),
        ]);
        if (empty($token['refresh_token']) || empty($token['scope']) || ! in_array(DriveClient::SCOPE, explode(' ', $token['scope']), true)) {
            throw new DriveException('Google did not grant offline file access. Reconnect and grant permission.');
        }

        $user = $this->client->about($token['access_token'])['user'];
        $expected = config('services.google_drive.account_email');
        if (filled($expected) && strcasecmp($expected, $user['emailAddress']) !== 0) {
            throw new DriveException('Choose the designated department Google account.');
        }

        Cache::lock('drive:configuration', 60)->block(5, function () use ($token, $user, $actor): void {
            $existing = GoogleDriveConnection::department();
            if ($existing && $existing->google_account_id !== $user['permissionId']) {
                throw new DriveException('Reconnect the original department account. Changing the archive owner requires a separate migration.');
            }

            $connection = $existing ?? new GoogleDriveConnection;
            $connection->forceFill([
                'google_account_id' => $user['permissionId'], 'account_email' => $user['emailAddress'],
                'refresh_token' => $token['refresh_token'], 'scopes' => $token['scope'],
                'connected_by' => $actor->id, 'connected_at' => now(),
                'tested_at' => null, 'enabled_at' => null, 'paused_at' => null, 'last_error' => null,
            ])->save();
            AuditLog::record('drive.connected', $connection);
        });
    }

    public function test(GoogleDriveConnection $connection): void
    {
        $this->refreshQuota($connection);
        if (! $connection->root_folder_id) {
            $connection->update(['root_folder_id' => $this->client->folder($connection, self::ROOT, 'root')]);
        }
        $root = $connection->root_folder_id ?? throw new DriveException('No archive folder is available.');
        $this->checkFolder($connection, $root);
        $id = $this->client->generateId($connection);
        $body = Str::random(64);
        $this->client->upload($connection, $id, $root, 'DTR connection check.txt', $body, 'text/plain');
        try {
            if ($this->client->download($connection, $id) !== $body) {
                throw new DriveException('The recovery test returned different content.');
            }
        } finally {
            $this->client->deleteProbe($connection, $id);
        }
        $connection->forceFill(['tested_at' => now(), 'paused_at' => null, 'last_error' => null])->save();
        AuditLog::record('drive.tested', $connection);
    }

    public function checkFolder(GoogleDriveConnection $connection, string $id, ?string $parent = null): void
    {
        try {
            $data = $this->client->metadata($connection, $id);
        } catch (DriveException $error) {
            if ($error->reason !== 'missing') {
                throw $error;
            }
            throw new DriveException('An archive folder is missing. Restore access before resuming.', 'privacy');
        }
        if (($data['id'] ?? null) !== $id || ($data['mimeType'] ?? null) !== 'application/vnd.google-apps.folder'
            || ($data['trashed'] ?? true) || ($data['shared'] ?? true) || ! ($data['ownedByMe'] ?? false)
            || ($parent !== null && ! in_array($parent, $data['parents'] ?? [], true))) {
            throw new DriveException('The archive folder is no longer private or in the expected location.', 'privacy');
        }
    }

    public function refreshQuota(GoogleDriveConnection $connection): void
    {
        $data = $this->client->about($connection);
        $expected = config('services.google_drive.account_email');
        if ($connection->google_account_id !== $data['user']['permissionId']
            || (filled($expected) && strcasecmp($expected, $data['user']['emailAddress']) !== 0)) {
            throw new DriveException('The Google account has changed.', 'authorization');
        }
        $quota = $data['storageQuota'] ?? [];
        $connection->forceFill([
            'quota_used' => $quota['usage'] ?? null, 'quota_limit' => $quota['limit'] ?? null, 'quota_checked_at' => now(),
        ])->save();
        if ($connection->quota_limit && $connection->quota_used >= $connection->quota_limit) {
            throw new DriveException('Google storage is full. Free space and test the connection again.', 'quota');
        }
    }

    public function pause(GoogleDriveConnection $connection, DriveException $error): void
    {
        if (in_array($error->reason, ['authorization', 'quota', 'privacy'], true)) {
            $connection->forceFill(['paused_at' => now(), 'enabled_at' => null, 'last_error' => $error->getMessage()])->save();
            AuditLog::record('drive.paused', $connection, newValues: ['reason' => $error->reason]);
        }
    }
}
