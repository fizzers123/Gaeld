<?php

namespace Plugins\RidingLessons\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Flips planned lessons whose end time has passed to awaiting_review so
 * they show up in the daily review queue and reminder counts.
 */
class MarkElapsedLessonsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        Lesson::withoutGlobalScope('organization')
            ->where('status', LessonStatus::Planned)
            ->where('ends_at', '<=', now())
            ->update(['status' => LessonStatus::AwaitingReview]);
    }
}
