<?php

namespace Plugins\RidingLessons\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Fired when a lesson is confirmed in the review flow. Extension point for
 * future messengers (e.g. a WhatsApp plugin sending the customer a summary).
 */
class LessonConfirmed
{
    use Dispatchable;

    public function __construct(public Lesson $lesson) {}
}
