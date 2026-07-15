<?php

namespace Plugins\RidingLessons\Actions;

use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Events\LessonConfirmed;
use Plugins\RidingLessons\Exceptions\InvalidLessonStateException;
use Plugins\RidingLessons\Jobs\CreateLessonInvoiceJob;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Confirms that a lesson took place and queues the draft invoice.
 */
class ConfirmLessonAction
{
    public function execute(Lesson $lesson): Lesson
    {
        if (! $lesson->isReviewable()) {
            throw new InvalidLessonStateException(
                "Lesson {$lesson->uuid} cannot be confirmed from status {$lesson->status->value}.",
            );
        }

        $lesson->update([
            'status' => LessonStatus::Confirmed,
            'reviewed_at' => now(),
        ]);

        if ($lesson->contact_id && (float) $lesson->price > 0) {
            CreateLessonInvoiceJob::dispatch($lesson->id);
        }

        LessonConfirmed::dispatch($lesson);

        return $lesson;
    }
}
