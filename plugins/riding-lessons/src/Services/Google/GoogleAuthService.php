<?php

namespace Plugins\RidingLessons\Services\Google;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google OAuth 2.0 (web flow) via plain HTTP — deliberately no google/apiclient:
 * the plugin-local vendor would shadow host packages (see IMPLEMENTATION.md
 * pitfall 8), and we only need three endpoints.
 */
class GoogleAuthService
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SCOPE = 'https://www.googleapis.com/auth/calendar';

    public function isConfigured(): bool
    {
        return filled(config('riding-lessons.google.client_id'))
            && filled(config('riding-lessons.google.client_secret'));
    }

    public function authUrl(string $state, string $redirectUri): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('riding-lessons.google.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => self::SCOPE.' email',
            'access_type' => 'offline',
            // Force the consent screen so Google always returns a refresh token.
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int, email: string|null}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => config('riding-lessons.google.client_id'),
            'client_secret' => config('riding-lessons.google.client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Google token exchange failed: '.$response->body());
        }

        $data = $response->json();

        return [
            'access_token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'] ?? '',
            'expires_in' => (int) ($data['expires_in'] ?? 3600),
            'email' => $this->emailFromIdToken($data['id_token'] ?? null),
        ];
    }

    /**
     * @return array{access_token: string, expires_in: int}
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        $response = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => config('riding-lessons.google.client_id'),
            'client_secret' => config('riding-lessons.google.client_secret'),
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Google token refresh failed: '.$response->body());
        }

        $data = $response->json();

        return [
            'access_token' => $data['access_token'],
            'expires_in' => (int) ($data['expires_in'] ?? 3600),
        ];
    }

    private function emailFromIdToken(?string $idToken): ?string
    {
        if (! $idToken) {
            return null;
        }

        // The id_token comes straight from Google over TLS — decoding the
        // payload without signature verification is fine for a display label.
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            return null;
        }

        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')) ?: '', true);

        return $payload['email'] ?? null;
    }
}
