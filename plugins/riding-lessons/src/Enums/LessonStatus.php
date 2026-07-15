<?php

namespace Plugins\RidingLessons\Enums;

enum LessonStatus: string
{
    case Planned = 'planned';
    case AwaitingReview = 'awaiting_review';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * Statuses that still need a review decision.
     *
     * @return array<int, self>
     */
    public static function reviewable(): array
    {
        return [self::Planned, self::AwaitingReview];
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Confirmed, self::Cancelled, self::NoShow], true);
    }
}
