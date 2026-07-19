<?php

namespace Tests\Feature\Plugins\RidingLessons;

use Plugins\RidingLessons\Jobs\SendDailyReminderJob;
use Plugins\RidingLessons\Models\PushSubscription;
use Plugins\RidingLessons\Services\PushService;

// Force the base class file to load first: it registers the plugin autoloader
// that the FakePushService declaration below needs.
class_exists(RidingLessonsTestCase::class);

class FakePushService extends PushService
{
    /** @var array<int, array{organizationId: string, title: string, body: string}> */
    public array $sent = [];

    public function isConfigured(): bool
    {
        return true;
    }

    public function sendToOrganization(string $organizationId, string $title, string $body): int
    {
        $this->sent[] = ['organizationId' => $organizationId, 'title' => $title, 'body' => $body];

        return 1;
    }
}

class PushFlowTest extends RidingLessonsTestCase
{
    private const SUBSCRIPTION = [
        'endpoint' => 'https://push.example.com/send/abc123',
        'keys' => [
            'p256dh' => 'BPubKeyFake',
            'auth' => 'authTokenFake',
        ],
        'contentEncoding' => 'aes128gcm',
    ];

    public function test_subscribe_stores_org_scoped_subscription(): void
    {
        $this->actAsOrg()
            ->postJson('/lessons/api/push/subscribe', self::SUBSCRIPTION)
            ->assertCreated();

        $subscription = PushSubscription::withoutGlobalScope('organization')->sole();
        $this->assertEquals($this->org->id, $subscription->organization_id);
        $this->assertEquals($this->user->id, $subscription->user_id);
        $this->assertEquals('BPubKeyFake', $subscription->public_key);

        // Same endpoint again updates instead of duplicating.
        $this->actAsOrg()->postJson('/lessons/api/push/subscribe', self::SUBSCRIPTION)->assertCreated();
        $this->assertSame(1, PushSubscription::withoutGlobalScope('organization')->count());
    }

    public function test_unsubscribe_removes_subscription(): void
    {
        $this->actAsOrg()->postJson('/lessons/api/push/subscribe', self::SUBSCRIPTION)->assertCreated();

        $this->actAsOrg()
            ->postJson('/lessons/api/push/unsubscribe', ['endpoint' => self::SUBSCRIPTION['endpoint']])
            ->assertOk();

        $this->assertSame(0, PushSubscription::withoutGlobalScope('organization')->count());
    }

    public function test_daily_reminder_sends_for_orgs_with_open_reviews(): void
    {
        $fake = new FakePushService;
        $this->app->instance(PushService::class, $fake);

        $this->actAsOrg()->postJson('/lessons/api/push/subscribe', self::SUBSCRIPTION)->assertCreated();
        $this->makeLesson();
        $this->makeLesson();

        (new SendDailyReminderJob)->handle($fake, app(\Plugins\RidingLessons\Services\StreakService::class), new \Plugins\RidingLessons\Support\ReminderCopywriter);

        $this->assertCount(1, $fake->sent);
        $this->assertEquals($this->org->id, $fake->sent[0]['organizationId']);
        $this->assertStringContainsString('2 Lektione', $fake->sent[0]['body']);
    }

    public function test_daily_reminder_skips_orgs_with_nothing_to_review(): void
    {
        $fake = new FakePushService;

        $this->actAsOrg()->postJson('/lessons/api/push/subscribe', self::SUBSCRIPTION)->assertCreated();
        // No awaiting lessons at all.

        (new SendDailyReminderJob)->handle($fake, app(\Plugins\RidingLessons\Services\StreakService::class), new \Plugins\RidingLessons\Support\ReminderCopywriter);

        $this->assertCount(0, $fake->sent);
    }

    public function test_pwa_assets_are_served_without_auth(): void
    {
        $this->get('/lessons/sw.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/javascript; charset=utf-8');

        $this->get('/lessons/manifest.webmanifest')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json');

        $this->get('/lessons/icon.svg')->assertOk();
    }
}
