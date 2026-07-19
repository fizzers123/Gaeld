<?php

namespace Tests\Feature\Plugins\RidingLessons;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Jobs\PushLessonToGoogleJob;
use Plugins\RidingLessons\Models\GoogleConnection;
use Plugins\RidingLessons\Models\Lesson;
use Plugins\RidingLessons\Services\Google\GoogleSyncService;

class GoogleSyncTest extends RidingLessonsTestCase
{
    private const EVENTS_URL = 'https://www.googleapis.com/calendar/v3/calendars/cal-1/events*';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'riding-lessons.google.client_id' => 'test-client-id',
            'riding-lessons.google.client_secret' => 'test-secret',
        ]);
    }

    private function makeConnection(): GoogleConnection
    {
        return GoogleConnection::withoutGlobalScope('organization')->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->user->id,
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'token_expires_at' => now()->addHour(),
            'calendar_id' => 'cal-1',
        ]);
    }

    public function test_connect_redirects_to_google_with_encrypted_state(): void
    {
        $response = $this->actAsOrg()->get('/lessons/google/connect');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth', $location);
        $this->assertStringContainsString('client_id=test-client-id', $location);
        $this->assertStringContainsString('access_type=offline', $location);

        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $state = Crypt::decrypt($query['state']);
        $this->assertEquals($this->org->id, $state['organization_id']);
        $this->assertEquals($this->user->id, $state['user_id']);
    }

    public function test_callback_stores_encrypted_connection_and_ensures_calendar(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fresh-access',
                'refresh_token' => 'fresh-refresh',
                'expires_in' => 3600,
            ]),
            'https://www.googleapis.com/calendar/v3/users/me/calendarList' => Http::response(['items' => []]),
            'https://www.googleapis.com/calendar/v3/calendars' => Http::response(['id' => 'new-cal']),
        ]);

        $state = Crypt::encrypt([
            'organization_id' => $this->org->id,
            'user_id' => $this->user->id,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        $this->actingAs($this->user)
            ->get('/lessons/google/callback?code=auth-code&state='.urlencode($state))
            ->assertRedirect('/lessons/app?google=connected');

        $connection = GoogleConnection::withoutGlobalScope('organization')->sole();
        $this->assertEquals('fresh-access', $connection->access_token);
        $this->assertEquals('new-cal', $connection->calendar_id);

        // Tokens must be encrypted at rest.
        $raw = DB::table('rl_google_connections')->value('access_token');
        $this->assertNotEquals('fresh-access', $raw);
    }

    public function test_callback_rejects_foreign_user_state(): void
    {
        $state = Crypt::encrypt([
            'organization_id' => $this->org->id,
            'user_id' => $this->user->id + 999,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        $this->actingAs($this->user)
            ->get('/lessons/google/callback?code=auth-code&state='.urlencode($state))
            ->assertRedirect('/lessons/app?google=error');

        $this->assertSame(0, GoogleConnection::withoutGlobalScope('organization')->count());
    }

    public function test_push_inserts_event_and_stores_id_quietly(): void
    {
        Bus::fake();
        $connection = $this->makeConnection();
        $lesson = $this->makeLesson();

        Http::fake([
            self::EVENTS_URL => Http::response(['id' => 'evt-1', 'etag' => '"etag-1"']),
        ]);

        app(GoogleSyncService::class)->pushLesson($connection, $lesson);

        $lesson->refresh();
        $this->assertEquals('evt-1', $lesson->google_event_id);
        $this->assertEquals('"etag-1"', $lesson->google_etag);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/calendars/cal-1/events')
                && $request->method() === 'POST'
                && str_contains($request['summary'], 'Anna Muster');
        });
    }

    public function test_push_removes_event_for_cancelled_lesson(): void
    {
        Bus::fake();
        $connection = $this->makeConnection();
        $lesson = $this->makeLesson([
            'status' => LessonStatus::Cancelled,
            'google_event_id' => 'evt-9',
        ]);

        Http::fake([self::EVENTS_URL => Http::response(null, 204)]);

        app(GoogleSyncService::class)->pushLesson($connection, $lesson);

        $this->assertNull($lesson->refresh()->google_event_id);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains($request->url(), 'evt-9'));
    }

    public function test_pull_imports_foreign_event_without_customer(): void
    {
        Bus::fake();
        $connection = $this->makeConnection();

        Http::fake([
            self::EVENTS_URL => Http::response([
                'items' => [[
                    'id' => 'foreign-1',
                    'etag' => '"e1"',
                    'status' => 'confirmed',
                    'summary' => 'Privatstund Mia',
                    'start' => ['dateTime' => now()->addDay()->toRfc3339String()],
                    'end' => ['dateTime' => now()->addDay()->addHour()->toRfc3339String()],
                ]],
                'nextSyncToken' => 'sync-1',
            ]),
        ]);

        app(GoogleSyncService::class)->pull($connection);

        $lesson = Lesson::where('google_event_id', 'foreign-1')->sole();
        $this->assertNull($lesson->contact_id);
        $this->assertEquals('Privatstund Mia', $lesson->title);
        $this->assertEquals(LessonStatus::Planned, $lesson->status);
        $this->assertEquals('sync-1', $connection->refresh()->sync_token);
    }

    public function test_pull_updates_planned_lesson_but_skips_echo_and_final(): void
    {
        Bus::fake();
        $connection = $this->makeConnection();

        $planned = $this->makeLesson([
            'status' => LessonStatus::Planned,
            'google_event_id' => 'evt-p',
            'google_etag' => '"old"',
        ]);
        $echo = $this->makeLesson([
            'status' => LessonStatus::Planned,
            'google_event_id' => 'evt-e',
            'google_etag' => '"same"',
        ]);
        $confirmed = $this->makeLesson([
            'status' => LessonStatus::Confirmed,
            'google_event_id' => 'evt-c',
            'google_etag' => '"old"',
        ]);

        $newStart = now()->addDays(2);
        $item = fn (string $id, string $etag) => [
            'id' => $id, 'etag' => $etag, 'status' => 'confirmed',
            'summary' => 'Verschobe',
            'start' => ['dateTime' => $newStart->toRfc3339String()],
            'end' => ['dateTime' => $newStart->copy()->addHour()->toRfc3339String()],
        ];

        Http::fake([
            self::EVENTS_URL => Http::response([
                'items' => [$item('evt-p', '"new"'), $item('evt-e', '"same"'), $item('evt-c', '"new"')],
                'nextSyncToken' => 'sync-2',
            ]),
        ]);

        app(GoogleSyncService::class)->pull($connection);

        $this->assertEquals('Verschobe', $planned->refresh()->title);
        $this->assertNotEquals('Verschobe', $echo->refresh()->title);
        $this->assertNotEquals('Verschobe', $confirmed->refresh()->title);
        $this->assertEquals(LessonStatus::Confirmed, $confirmed->status);
    }

    public function test_pull_deletes_lesson_for_cancelled_event_unless_reviewed(): void
    {
        Bus::fake();
        $connection = $this->makeConnection();

        $planned = $this->makeLesson(['status' => LessonStatus::Planned, 'google_event_id' => 'evt-del']);
        $confirmed = $this->makeLesson(['status' => LessonStatus::Confirmed, 'google_event_id' => 'evt-keep']);

        Http::fake([
            self::EVENTS_URL => Http::response([
                'items' => [
                    ['id' => 'evt-del', 'status' => 'cancelled'],
                    ['id' => 'evt-keep', 'status' => 'cancelled'],
                ],
                'nextSyncToken' => 'sync-3',
            ]),
        ]);

        app(GoogleSyncService::class)->pull($connection);

        $this->assertSoftDeleted('rl_lessons', ['id' => $planned->id]);
        $this->assertNull($confirmed->refresh()->deleted_at);
    }

    public function test_pull_recovers_from_expired_sync_token(): void
    {
        Bus::fake();
        $connection = $this->makeConnection();
        $connection->sync_token = 'expired';
        $connection->saveQuietly();

        Http::fake([
            self::EVENTS_URL => Http::sequence()
                ->push(null, 410)
                ->push(['items' => [], 'nextSyncToken' => 'fresh-token']),
        ]);

        app(GoogleSyncService::class)->pull($connection);

        $this->assertEquals('fresh-token', $connection->refresh()->sync_token);
    }

    public function test_observer_dispatches_push_job_only_when_connected(): void
    {
        Bus::fake();

        $this->makeLesson();
        Bus::assertNotDispatched(PushLessonToGoogleJob::class);

        $this->makeConnection();
        $this->makeLesson();
        Bus::assertDispatched(PushLessonToGoogleJob::class, 1);
    }

    public function test_status_and_disconnect_endpoints(): void
    {
        $this->actAsOrg()->getJson('/lessons/api/google/status')
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('connected', false);

        $this->makeConnection();

        $this->actAsOrg()->getJson('/lessons/api/google/status')
            ->assertJsonPath('connected', true);

        $this->actAsOrg()->postJson('/lessons/api/google/disconnect')->assertOk();
        $this->assertSame(0, GoogleConnection::withoutGlobalScope('organization')->count());
    }
}
