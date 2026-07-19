<?php

namespace Plugins\RidingLessons\Observers;

use Plugins\RidingLessons\Jobs\PushLessonToGoogleJob;
use Plugins\RidingLessons\Models\GoogleConnection;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Mirrors lesson changes to Google Calendar.
 *
 * Sync-originated writes use saveQuietly()/deleteQuietly(), so this observer
 * only fires for changes made by the user — no push/pull loops.
 */
class LessonObserver
{
    public function created(Lesson $lesson): void
    {
        $this->push($lesson);
    }

    public function updated(Lesson $lesson): void
    {
        $this->push($lesson);
    }

    public function deleted(Lesson $lesson): void
    {
        if ($lesson->google_event_id) {
            $this->push($lesson);
        }
    }

    private function push(Lesson $lesson): void
    {
        $hasConnection = GoogleConnection::withoutGlobalScope('organization')
            ->where('organization_id', $lesson->organization_id)
            ->exists();

        if ($hasConnection) {
            PushLessonToGoogleJob::dispatch($lesson->id);
        }
    }
}
