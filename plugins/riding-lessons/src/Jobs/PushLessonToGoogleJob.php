<?php

namespace Plugins\RidingLessons\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Plugins\RidingLessons\Models\GoogleConnection;
use Plugins\RidingLessons\Models\Lesson;
use Plugins\RidingLessons\Services\Google\GoogleSyncService;

class PushLessonToGoogleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 300];

    public function __construct(private int $lessonId) {}

    public function handle(GoogleSyncService $sync): void
    {
        $lesson = Lesson::withoutGlobalScope('organization')
            ->withTrashed()
            ->with('contact')
            ->find($this->lessonId);

        if (! $lesson) {
            return; // force-deleted meanwhile
        }

        $connection = GoogleConnection::withoutGlobalScope('organization')
            ->where('organization_id', $lesson->organization_id)
            ->first();

        if (! $connection) {
            return;
        }

        $sync->pushLesson($connection, $lesson);
    }
}
