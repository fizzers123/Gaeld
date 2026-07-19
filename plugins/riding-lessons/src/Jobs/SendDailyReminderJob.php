<?php

namespace Plugins\RidingLessons\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Plugins\RidingLessons\Models\Lesson;
use Plugins\RidingLessons\Models\PushSubscription;
use Plugins\RidingLessons\Services\PushService;
use Plugins\RidingLessons\Services\StreakService;
use Plugins\RidingLessons\Support\ReminderCopywriter;

/**
 * Evening nudge: one push per organization that still has lessons to review.
 * Runs in queue context — all queries scope organization_id explicitly.
 */
class SendDailyReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(PushService $push, StreakService $streaks, ReminderCopywriter $copy): void
    {
        if (! $push->isConfigured()) {
            return;
        }

        $organizationIds = PushSubscription::withoutGlobalScope('organization')
            ->distinct()
            ->pluck('organization_id');

        foreach ($organizationIds as $organizationId) {
            $openCount = Lesson::withoutGlobalScope('organization')
                ->where('organization_id', $organizationId)
                ->awaitingReview()
                ->count();

            if ($openCount === 0) {
                continue; // Nothing to review — no nagging.
            }

            $streak = $streaks->current($organizationId);
            $message = $copy->dailyReminder($openCount, $streak['current']);

            $push->sendToOrganization($organizationId, $message['title'], $message['body']);
        }
    }
}
