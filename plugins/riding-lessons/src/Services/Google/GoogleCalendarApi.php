<?php

namespace Plugins\RidingLessons\Services\Google;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Plugins\RidingLessons\Models\GoogleConnection;
use RuntimeException;

/**
 * Thin Google Calendar v3 REST wrapper bound to one connection.
 * Transparently refreshes the access token when it is about to expire.
 */
class GoogleCalendarApi
{
    private const BASE = 'https://www.googleapis.com/calendar/v3';

    public function __construct(
        private GoogleConnection $connection,
        private GoogleAuthService $auth,
    ) {}

    /** @return array<string, mixed> */
    public function listCalendars(): array
    {
        return $this->request('GET', '/users/me/calendarList')->json();
    }

    /** @return array<string, mixed> */
    public function createCalendar(string $summary, string $timezone): array
    {
        return $this->request('POST', '/calendars', [
            'summary' => $summary,
            'timeZone' => $timezone,
        ])->json();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function listEvents(string $calendarId, array $query): Response
    {
        return $this->request('GET', '/calendars/'.urlencode($calendarId).'/events', $query);
    }

    /** @param  array<string, mixed>  $event
     * @return array<string, mixed> */
    public function insertEvent(string $calendarId, array $event): array
    {
        return $this->request('POST', '/calendars/'.urlencode($calendarId).'/events', $event)->json();
    }

    /** @param  array<string, mixed>  $event
     * @return array<string, mixed> */
    public function patchEvent(string $calendarId, string $eventId, array $event): array
    {
        return $this->request('PATCH', '/calendars/'.urlencode($calendarId).'/events/'.urlencode($eventId), $event)->json();
    }

    public function deleteEvent(string $calendarId, string $eventId): void
    {
        $this->request('DELETE', '/calendars/'.urlencode($calendarId).'/events/'.urlencode($eventId), allow: [404, 410]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $allow  extra acceptable status codes
     */
    private function request(string $method, string $path, array $payload = [], array $allow = []): Response
    {
        $this->ensureFreshToken();

        $request = Http::withToken($this->connection->access_token)->acceptJson();

        $response = match ($method) {
            'GET' => $request->get(self::BASE.$path, $payload),
            'POST' => $request->post(self::BASE.$path, $payload),
            'PATCH' => $request->patch(self::BASE.$path, $payload),
            'DELETE' => $request->delete(self::BASE.$path),
            default => throw new RuntimeException("Unsupported method {$method}"),
        };

        if ($response->failed() && ! in_array($response->status(), $allow, true)) {
            // 410 on events.list means the sync token expired — callers handle it.
            if (! ($response->status() === 410 && str_contains($path, '/events'))) {
                throw new RuntimeException(
                    "Google Calendar {$method} {$path} failed ({$response->status()}): ".$response->body(),
                );
            }
        }

        return $response;
    }

    private function ensureFreshToken(): void
    {
        if (! $this->connection->tokenNeedsRefresh()) {
            return;
        }

        $fresh = $this->auth->refreshAccessToken($this->connection->refresh_token);

        $this->connection->access_token = $fresh['access_token'];
        $this->connection->token_expires_at = now()->addSeconds($fresh['expires_in']);
        $this->connection->saveQuietly();
    }
}
