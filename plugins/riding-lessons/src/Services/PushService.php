<?php

namespace Plugins\RidingLessons\Services;

use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Plugins\RidingLessons\Models\PushSubscription;

/**
 * Web Push wrapper around minishlink/web-push (plugin-local vendor).
 *
 * Send methods work in queue context: subscriptions are scoped explicitly by
 * organization_id, never via the session-bound global scope.
 */
class PushService
{
    public function isConfigured(): bool
    {
        return filled(config('riding-lessons.vapid.public_key'))
            && filled(config('riding-lessons.vapid.private_key'));
    }

    /**
     * Store (or refresh) a browser subscription for a user.
     *
     * @param  array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string}  $payload
     */
    public function subscribe(string $organizationId, int $userId, array $payload): PushSubscription
    {
        return PushSubscription::withoutGlobalScope('organization')->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $payload['endpoint'])],
            [
                'organization_id' => $organizationId,
                'user_id' => $userId,
                'endpoint' => $payload['endpoint'],
                'public_key' => $payload['keys']['p256dh'],
                'auth_token' => $payload['keys']['auth'],
                'content_encoding' => $payload['contentEncoding'] ?? 'aes128gcm',
            ],
        );
    }

    public function unsubscribe(string $endpoint): void
    {
        PushSubscription::withoutGlobalScope('organization')
            ->where('endpoint_hash', hash('sha256', $endpoint))
            ->delete();
    }

    /**
     * Push a notification to every subscription of an organization.
     * Expired/gone subscriptions are pruned along the way.
     */
    public function sendToOrganization(string $organizationId, string $title, string $body): int
    {
        if (! $this->isConfigured()) {
            Log::info('Riding lessons: VAPID keys not configured, skipping push.');

            return 0;
        }

        $subscriptions = PushSubscription::withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->get();

        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $webPush = $this->makeClient();
        $payload = json_encode([
            'title' => $title,
            'body' => $body,
            'url' => '/lessons/app',
        ]);

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => $subscription->content_encoding,
            ]), $payload);
        }

        $sent = 0;
        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;

                continue;
            }

            if ($report->isSubscriptionExpired()) {
                $this->unsubscribe($report->getEndpoint());
            } else {
                Log::warning("Riding lessons: push failed for {$report->getEndpoint()}: {$report->getReason()}");
            }
        }

        return $sent;
    }

    protected function makeClient(): WebPush
    {
        return new WebPush([
            'VAPID' => [
                'subject' => config('riding-lessons.vapid.subject'),
                'publicKey' => config('riding-lessons.vapid.public_key'),
                'privateKey' => config('riding-lessons.vapid.private_key'),
            ],
        ]);
    }
}
