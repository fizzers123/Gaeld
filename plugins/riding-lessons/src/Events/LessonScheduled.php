<?php

namespace Plugins\RidingLessons\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Fired when a new lesson is planned. Extension point for future messengers.
 */
class LessonScheduled
{
    use Dispatchable;

    public function __construct(public Lesson $lesson) {}
}
