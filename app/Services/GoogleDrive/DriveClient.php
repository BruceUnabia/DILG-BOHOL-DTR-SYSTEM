<?php

namespace App\Services\GoogleDrive;

use App\Models\GoogleDriveConnection;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class DriveClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';

    private const API = 'https://www.googleapis.com/drive/v3/';

    private const FIELDS = 'id,parents,trashed,mimeType,size,sha256Checksum,md5Checksum,ownedByMe,shared,capabilities(canDownload)';

    private ?string $accessToken = null;

    private ?int $connectionId = null;

    private int $expires = 0;

    private function http(): PendingRequest
    {
        return Http::connectTimeout(4)->timeout(12)->withoutRedirecting();
    }

    /** @param array<string,string> $grant
     * @return array{access_token:string,refresh_token?:string,expires_in?:int,scope?:string}
     */
    public function token(array $grant): array
    {
        try {
            $response = $this->http()->asForm()->post('https://oauth2.googleapis.com/token', [
                ...$grant,
                'client_id' => config('services.google_drive.client_id'),
                'client_secret' => config('services.google_drive.client_secret'),
            ]);
        } catch (ConnectionException) {
            throw new DriveException('Could not reach Google. Try again later.', retryable: true);
        }

        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            if ($response->serverError() || $response->status() === 429) {
                throw new DriveException('Google sign-in is temporarily unavailable.', retryable: true);
            }

            throw new DriveException('Authorization expired or was denied. Reconnect the department account.', 'authorization');
        }

        return $response->json();
    }

    private function access(GoogleDriveConnection $connection): string
    {
        if ($this->connectionId === $connection->id && $this->accessToken !== null && $this->expires > time()) {
            return $this->accessToken;
        }

        try {
            $tokens = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token]);
        } catch (DecryptException) {
            throw new DriveException('Cannot read the saved connection. Reconnect the department account.', 'authorization');
        }

        $this->connectionId = $connection->id;
        $this->expires = time() + ($tokens['expires_in'] ?? 3600) - 60;

        return $this->accessToken = $tokens['access_token'];
    }

    /**
     * @param  array<string,mixed>  $options
     */
    private function send(GoogleDriveConnection|string $account, string $method, string $url, array $options = []): Response
    {
        try {
            $token = is_string($account) ? $account : $this->access($account);
            $response = $this->http()->withToken($token)->send($method, $url, $options);
        } catch (ConnectionException) {
            throw new DriveException('Drive did not respond. The file will be checked again.', retryable: true);
        }

        if ($response->successful()) {
            return $response;
        }

        $reason = $response->json('error.errors.0.reason');
        throw match (true) {
            $response->status() === 401 => new DriveException('Reconnect the department account.', 'authorization'),
            $reason === 'storageQuotaExceeded' => new DriveException('Google storage is full. Free space and test the connection again.', 'quota'),
            $response->status() === 409 => new DriveException('Drive already has this file ID.', 'conflict'),
            $response->status() === 404 => new DriveException('The file is missing or no longer accessible.', 'missing'),
            $response->serverError(), in_array($response->status(), [408, 429], true),
            in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded'], true) => new DriveException('Drive is busy. Try again later.', retryable: true),
            default => new DriveException('Drive denied this operation. Check account and folder access.'),
        };
    }

    /** @return array{user:array{emailAddress:string,permissionId:string},storageQuota?:array{usage?:string,limit?:string}} */
    public function about(GoogleDriveConnection|string $account): array
    {
        $data = $this->send($account, 'GET', self::API.'about', [
            'query' => ['fields' => 'user(emailAddress,permissionId),storageQuota(usage,limit)'],
        ])->json();

        if (empty($data['user']['emailAddress']) || empty($data['user']['permissionId'])) {
            throw new DriveException('Google did not identify the department account.');
        }

        return $data;
    }

    public function generateId(GoogleDriveConnection $account): string
    {
        $id = $this->send($account, 'GET', self::API.'files/generateIds', ['query' => ['count' => 1]])->json('ids.0');
        if (! is_string($id) || $id === '') {
            throw new DriveException('Drive did not reserve a file ID.', retryable: true);
        }

        return $id;
    }

    /** @return array<string,mixed> */
    public function metadata(GoogleDriveConnection $account, string $id): array
    {
        return $this->send($account, 'GET', self::API.'files/'.rawurlencode($id), [
            'query' => ['fields' => self::FIELDS],
        ])->json();
    }

    public function folder(GoogleDriveConnection $account, string $name, string $parent): string
    {
        $escaped = str_replace(['\\', "'"], ['\\\\', "\\'"], $name);
        $query = "trashed = false and mimeType = 'application/vnd.google-apps.folder' and name = '$escaped' and '$parent' in parents and appProperties has { key='dtr' and value='captures' }";
        $folders = $this->send($account, 'GET', self::API.'files', ['query' => [
            'q' => $query, 'fields' => 'files(id,shared,ownedByMe)', 'pageSize' => 2,
        ]])->json('files');
        if (! is_array($folders) || count($folders) > 1) {
            throw new DriveException('Drive returned ambiguous archive folders. Review the destination.');
        }

        $folder = $folders[0] ?? $this->send($account, 'POST', self::API.'files', [
            'query' => ['fields' => 'id,shared,ownedByMe'],
            'json' => [
                'name' => $name, 'parents' => [$parent], 'mimeType' => 'application/vnd.google-apps.folder',
                'appProperties' => ['dtr' => 'captures'],
            ],
        ])->json();
        if (empty($folder['id']) || ! ($folder['ownedByMe'] ?? false) || ($folder['shared'] ?? true)) {
            throw new DriveException('The archive folder must be private and owned by the department account.', 'privacy');
        }

        return $folder['id'];
    }

    public function upload(GoogleDriveConnection $account, string $id, string $parent, string $name, string $bytes, string $mime = 'image/jpeg'): void
    {
        $boundary = 'dtr_'.Str::random(32);
        $metadata = json_encode(['id' => $id, 'name' => $name, 'parents' => [$parent], 'mimeType' => $mime], JSON_THROW_ON_ERROR);
        $body = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$metadata\r\n"
            ."--$boundary\r\nContent-Type: $mime\r\n\r\n".$bytes."\r\n--$boundary--\r\n";

        try {
            $this->send($account, 'POST', 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart', [
                'headers' => ['Content-Type' => 'multipart/related; boundary='.$boundary], 'body' => $body,
            ]);
        } catch (DriveException $error) {
            if ($error->reason !== 'conflict' || $mime !== 'image/jpeg') {
                throw $error;
            }
            // A timed-out upload may already exist. Its reserved ID still needs verification.
        }
    }

    public function download(GoogleDriveConnection $account, string $id): string
    {
        return $this->send($account, 'GET', self::API.'files/'.rawurlencode($id), ['query' => ['alt' => 'media']])->body();
    }

    public function deleteProbe(GoogleDriveConnection $account, string $id): void
    {
        $this->send($account, 'DELETE', self::API.'files/'.rawurlencode($id));
    }
}
