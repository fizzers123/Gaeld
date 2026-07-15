<?php

namespace Plugins\RidingLessons\Actions;

use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Exceptions\InvalidLessonStateException;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Marks a lesson as cancelled or as a no-show. Neither is invoiced.
 */
class CancelLessonAction
{
    public function execute(Lesson $lesson, bool $noShow = false): Lesson
    {
        if (! $lesson->isReviewable()) {
            throw new InvalidLessonStateException(
                "Lesson {$lesson->uuid} cannot be cancelled from status {$lesson->status->value}.",
            );
        }

        $lesson->update([
            'status' => $noShow ? LessonStatus::NoShow : LessonStatus::Cancelled,
            'reviewed_at' => now(),
        ]);

        return $lesson;
    }
}
