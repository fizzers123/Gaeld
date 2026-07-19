<?php

namespace Plugins\RidingLessons\Services;

use Illuminate\Support\Carbon;
use Plugins\RidingLessons\Models\Lesson;
use Plugins\RidingLessons\Models\ReviewStreak;

/**
 * Duolingo-style review streak per organization.
 *
 * A day counts once she reviews at least one lesson that day (Europe/Zurich).
 * Days without any lessons ending are a free pass: they neither extend nor
 * break the streak. Days that HAD lessons but saw no review reset it.
 *
 * Works in HTTP and queue context: everything is scoped explicitly by
 * organization_id, never via the session-bound global scope.
 */
class StreakService
{
    public function recordReview(Lesson $lesson): void
    {
        $timezone = config('riding-lessons.timezone');
        $today = Carbon::now($timezone)->startOfDay();

        $streak = ReviewStreak::withoutGlobalScope('organization')
            ->firstOrCreate(['organization_id' => $lesson->organization_id]);

        $last = $streak->last_review_date
            ? Carbon::parse($streak->last_review_date, $timezone)->startOfDay()
            : null;

        if ($last?->equalTo($today)) {
            return; // Already counted today.
        }

        if ($last === null) {
            $streak->current_streak = 1;
        } elseif ($this->hasLessonDaysBetween($lesson->organization_id, $last, $today, $timezone)) {
            // She skipped a day that had lessons to review — streak restarts.
            $streak->current_streak = 1;
        } else {
            $streak->current_streak += 1;
        }

        $streak->longest_streak = max($streak->longest_streak, $streak->current_streak);
        $streak->last_review_date = $today->toDateString();
        $streak->save();
    }

    /** @return array{current: int, longest: int, reviewed_today: bool} */
    public function current(string $organizationId): array
    {
        $timezone = config('riding-lessons.timezone');
        $today = Carbon::now($timezone)->toDateString();

        $streak = ReviewStreak::withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->first();

        if (! $streak) {
            return ['current' => 0, 'longest' => 0, 'reviewed_today' => false];
        }

        $reviewedToday = $streak->last_review_date !== null
            && Carbon::parse($streak->last_review_date, $timezone)->toDateString() === $today;

        // A stale streak (missed a lesson day since the last review) shows as
        // broken even before the next review writes the reset.
        $current = $streak->current_streak;
        if ($streak->last_review_date !== null && ! $reviewedToday) {
            $last = Carbon::parse($streak->last_review_date, $timezone)->startOfDay();
            $todayStart = Carbon::now($timezone)->startOfDay();
            if ($this->hasLessonDaysBetween($organizationId, $last, $todayStart, $timezone)) {
                $current = 0;
            }
        }

        return [
            'current' => $current,
            'longest' => $streak->longest_streak,
            'reviewed_today' => $reviewedToday,
        ];
    }

    /**
     * Whether any lesson ended on a day strictly between $from and $to
     * (exclusive on both ends) — i.e. a day she should have reviewed.
     */
    private function hasLessonDaysBetween(string $organizationId, Carbon $from, Carbon $to, string $timezone): bool
    {
        $start = $from->copy()->addDay(); // first day after the last review
        if ($start->greaterThanOrEqualTo($to)) {
            return false; // Consecutive days — nothing in between.
        }

        return Lesson::withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->where('ends_at', '>=', $start->copy()->timezone('UTC'))
            ->where('ends_at', '<', $to->copy()->timezone('UTC'))
            ->exists();
    }
}
