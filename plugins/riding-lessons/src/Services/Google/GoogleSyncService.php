<?php

namespace Plugins\RidingLessons\Services\Google;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Models\GoogleConnection;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Two-way sync between rl_lessons and a dedicated "Reitstunde" Google calendar.
 *
 * Loop protection: every write that originates from sync uses saveQuietly()
 * (no observer → no push job), and pulls skip events whose etag matches what
 * we stored at push time (echo suppression).
 */
class GoogleSyncService
{
    public const CALENDAR_NAME = 'Reitstunde';

    public function __construct(private GoogleAuthService $auth) {}

    public function api(GoogleConnection $connection): GoogleCalendarApi
    {
        return new GoogleCalendarApi($connection, $this->auth);
    }

    /**
     * Find or create the dedicated lesson calendar; stores its id.
     */
    public function ensureCalendar(GoogleConnection $connection): string
    {
        if ($connection->calendar_id) {
            return $connection->calendar_id;
        }

        $api = $this->api($connection);

        $existing = collect($api->listCalendars()['items'] ?? [])
            ->first(fn (array $cal) => ($cal['summary'] ?? '') === self::CALENDAR_NAME);

        $calendarId = $existing['id']
            ?? $api->createCalendar(self::CALENDAR_NAME, config('riding-lessons.timezone'))['id'];

        $connection->calendar_id = $calendarId;
        $connection->saveQuietly();

        return $calendarId;
    }

    /**
     * Mirror one lesson to Google: insert, update, or (when cancelled/deleted)
     * remove its event.
     */
    public function pushLesson(GoogleConnection $connection, Lesson $lesson): void
    {
        $calendarId = $this->ensureCalendar($connection);
        $api = $this->api($connection);

        $gone = $lesson->trashed()
            || in_array($lesson->status, [LessonStatus::Cancelled, LessonStatus::NoShow], true);

        if ($gone) {
            if ($lesson->google_event_id) {
                $api->deleteEvent($calendarId, $lesson->google_event_id);
                $lesson->google_event_id = null;
                $lesson->google_etag = null;
                $lesson->google_synced_at = now();
                $lesson->saveQuietly();
            }

            return;
        }

        $event = $this->eventPayload($lesson);

        $result = $lesson->google_event_id
            ? $api->patchEvent($calendarId, $lesson->google_event_id, $event)
            : $api->insertEvent($calendarId, $event);

        $lesson->google_event_id = $result['id'] ?? $lesson->google_event_id;
        $lesson->google_etag = $result['etag'] ?? null;
        $lesson->google_synced_at = now();
        $lesson->saveQuietly();
    }

    /**
     * Incremental pull via syncToken; falls back to a full 30-day resync when
     * Google reports the token expired (HTTP 410).
     */
    public function pull(GoogleConnection $connection): void
    {
        $calendarId = $this->ensureCalendar($connection);
        $api = $this->api($connection);

        $query = $connection->sync_token
            ? ['syncToken' => $connection->sync_token]
            : ['timeMin' => now()->subDays(30)->toRfc3339String(), 'singleEvents' => 'true'];

        $pageToken = null;

        do {
            $response = $api->listEvents($calendarId, array_filter([
                ...$query,
                'pageToken' => $pageToken,
            ]));

            if ($response->status() === 410) {
                // Sync token expired — full resync.
                Log::info("Riding lessons: Google sync token expired for org {$connection->organization_id}, resyncing.");
                $connection->sync_token = null;
                $connection->saveQuietly();
                $this->pull($connection);

                return;
            }

            $data = $response->json();

            foreach ($data['items'] ?? [] as $event) {
                $this->applyEvent($connection, $event);
            }

            $pageToken = $data['nextPageToken'] ?? null;

            if (isset($data['nextSyncToken'])) {
                $connection->sync_token = $data['nextSyncToken'];
            }
        } while ($pageToken);

        $connection->last_synced_at = now();
        $connection->saveQuietly();
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function applyEvent(GoogleConnection $connection, array $event): void
    {
        $lesson = Lesson::withoutGlobalScope('organization')
            ->withTrashed()
            ->where('organization_id', $connection->organization_id)
            ->where('google_event_id', $event['id'] ?? '')
            ->first();

        if (($event['status'] ?? '') === 'cancelled') {
            // Deleted in Google → drop the lesson unless it is already
            // reviewed or invoiced; those must never be mutated by sync.
            if ($lesson && ! $lesson->trashed() && ! $lesson->status->isFinal() && $lesson->invoice_id === null) {
                $lesson->deleteQuietly(); // no observer → no push echo back to Google
            }

            return;
        }

        // All-day events carry 'date' instead of 'dateTime' — not lessons.
        $start = $event['start']['dateTime'] ?? null;
        $end = $event['end']['dateTime'] ?? null;
        if (! $start || ! $end) {
            return;
        }

        if ($lesson) {
            if ($lesson->trashed() || $lesson->status->isFinal()) {
                return; // Never resurrect or mutate reviewed lessons.
            }
            if (($event['etag'] ?? null) === $lesson->google_etag) {
                return; // Echo of our own push.
            }

            $lesson->forceFill([
                'title' => $event['summary'] ?? $lesson->title,
                'starts_at' => Carbon::parse($start),
                'ends_at' => Carbon::parse($end),
                'location' => $event['location'] ?? $lesson->location,
                'google_etag' => $event['etag'] ?? null,
                'google_synced_at' => now(),
            ])->saveQuietly();

            return;
        }

        // Foreign event in the Reitstunde calendar → import as a lesson without
        // a customer; the review UI asks to pick one before invoicing.
        $imported = new Lesson([
            'organization_id' => $connection->organization_id,
            'contact_id' => null,
            'title' => $event['summary'] ?? 'Reitstunde',
            'starts_at' => Carbon::parse($start),
            'ends_at' => Carbon::parse($end),
            'location' => $event['location'] ?? null,
            'price' => 0,
            'currency' => 'CHF',
            'status' => LessonStatus::Planned,
            'notes' => $event['description'] ?? null,
            'google_event_id' => $event['id'],
            'google_etag' => $event['etag'] ?? null,
            'google_synced_at' => now(),
        ]);
        $imported->saveQuietly();
    }

    /** @return array<string, mixed> */
    private function eventPayload(Lesson $lesson): array
    {
        $timezone = config('riding-lessons.timezone');

        $summary = $lesson->displayName();
        if ($lesson->contact) {
            $summary .= ' – '.$lesson->contact->name;
        }

        return [
            'summary' => $summary,
            'description' => $lesson->notes ?? '',
            'location' => $lesson->location ?? '',
            'start' => ['dateTime' => $lesson->starts_at->toRfc3339String(), 'timeZone' => $timezone],
            'end' => ['dateTime' => $lesson->ends_at->toRfc3339String(), 'timeZone' => $timezone],
            'extendedProperties' => ['private' => ['rl_uuid' => $lesson->uuid]],
        ];
    }
}
