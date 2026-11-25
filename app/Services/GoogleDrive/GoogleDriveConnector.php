<?php

namespace App\Services\GoogleDrive;

use App\Models\GoogleDriveConnection;
use App\Models\User;
use Google\Client;
use Google\Service\Drive;

/**
 * Handles OAuth 2.0 for the Google account that owns the verification photos.
 *
 * The refresh token is stored encrypted in the database (google_drive_connections). Setting
 * GOOGLE_DRIVE_REFRESH_TOKEN in .env overrides the stored token.
 */
class GoogleDriveConnector
{
    public function isConfigured(): bool
    {
        return filled(config('services.google_drive.client_id'))
            && filled(config('services.google_drive.client_secret'))
            && filled(config('services.google_drive.redirect_uri'));
    }

    public function connection(): ?GoogleDriveConnection
    {
        return GoogleDriveConnection::query()->latest('id')->first();
    }

    public function isConnected(): bool
    {
        return filled(config('services.google_drive.refresh_token')) || $this->connection() !== null;
    }

    /**
     * The Google consent-screen URL the administrator is sent to.
     */
    public function authorizationUrl(string $state): string
    {
        $client = $this->makeClient();
        $client->setState($state);

        return $client->createAuthUrl();
    }

    /**
     * Exchange the authorization code from Google's redirect for a refresh token and store it.
     */
    public function connect(string $authorizationCode, User $administrator): GoogleDriveConnection
    {
        $client = $this->makeClient();
        $token = $client->fetchAccessTokenWithAuthCode($authorizationCode);

        if (isset($token['error'])) {
            throw GoogleDriveException::authorizationFailed((string) ($token['error_description'] ?? $token['error']));
        }

        $refreshToken = $client->getRefreshToken();

        if (blank($refreshToken)) {
            throw GoogleDriveException::authorizationFailed(
                'Google did not return a refresh token. Remove the app at myaccount.google.com/permissions and connect again',
            );
        }

        $email = (new Drive($client))->about->get(['fields' => 'user(emailAddress)'])->getUser()?->getEmailAddress();
        $previous = $this->connection();

        GoogleDriveConnection::query()->delete();

        return GoogleDriveConnection::create([
            'account_email' => $email,
            'refresh_token' => $refreshToken,
            'scopes' => is_string($token['scope'] ?? null) ? $token['scope'] : null,
            'root_folder_id' => $previous?->account_email === $email ? $previous?->root_folder_id : null,
            'connected_by' => $administrator->id,
            'connected_at' => now(),
        ]);
    }

    public function disconnect(): void
    {
        GoogleDriveConnection::query()->delete();
    }

    /**
     * A client holding a fresh access token for the connected account.
     */
    public function authorizedClient(): Client
    {
        $refreshToken = config('services.google_drive.refresh_token') ?: $this->connection()?->refresh_token;

        if (blank($refreshToken)) {
            throw GoogleDriveException::notConnected();
        }

        $client = $this->makeClient();
        $token = $client->fetchAccessTokenWithRefreshToken((string) $refreshToken);

        if (isset($token['error'])) {
            throw GoogleDriveException::authorizationFailed((string) ($token['error_description'] ?? $token['error']));
        }

        return $client;
    }

    public function makeClient(): Client
    {
        if (! $this->isConfigured()) {
            throw GoogleDriveException::notConfigured();
        }

        $client = new Client;
        $client->setApplicationName((string) config('app.name'));
        $client->setClientId((string) config('services.google_drive.client_id'));
        $client->setClientSecret((string) config('services.google_drive.client_secret'));
        $client->setRedirectUri((string) config('services.google_drive.redirect_uri'));
        $client->setScopes((array) config('services.google_drive.scopes'));
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        return $client;
    }
}
