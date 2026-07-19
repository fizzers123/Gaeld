<?php

namespace Tests\Feature\Plugins\RidingLessons;

use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Models\ReviewStreak;
use Plugins\RidingLessons\Services\StreakService;

class StreakFlowTest extends RidingLessonsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Midday UTC: the UTC and Europe/Zurich calendar days agree, so
        // relative-day fixtures can't straddle midnight.
        $this->travelTo(now()->startOfDay()->addHours(12));
    }

    private function streakRow(): ReviewStreak
    {
        return ReviewStreak::withoutGlobalScope('organization')
            ->where('organization_id', $this->org->id)
            ->firstOrFail();
    }

    public function test_first_review_starts_a_streak(): void
    {
        $lesson = $this->makeLesson();

        $this->actAsOrg()->postJson("/lessons/api/lessons/{$lesson->uuid}/confirm")->assertOk();

        $streak = $this->streakRow();
        $this->assertSame(1, $streak->current_streak);
        $this->assertSame(1, $streak->longest_streak);
    }

    public function test_multiple_reviews_same_day_count_once(): void
    {
        $this->actAsOrg()->postJson('/lessons/api/lessons/'.$this->makeLesson()->uuid.'/confirm')->assertOk();
        $this->actAsOrg()->postJson('/lessons/api/lessons/'.$this->makeLesson()->uuid.'/cancel')->assertOk();

        $this->assertSame(1, $this->streakRow()->current_streak);
    }

    public function test_consecutive_day_review_increments(): void
    {
        $timezone = config('riding-lessons.timezone');
        ReviewStreak::create([
            'organization_id' => $this->org->id,
            'current_streak' => 3,
            'longest_streak' => 3,
            'last_review_date' => now($timezone)->subDay()->toDateString(),
        ]);

        $this->actAsOrg()->postJson('/lessons/api/lessons/'.$this->makeLesson()->uuid.'/confirm')->assertOk();

        $streak = $this->streakRow();
        $this->assertSame(4, $streak->current_streak);
        $this->assertSame(4, $streak->longest_streak);
    }

    public function test_missed_lesson_day_resets_streak(): void
    {
        $timezone = config('riding-lessons.timezone');
        ReviewStreak::create([
            'organization_id' => $this->org->id,
            'current_streak' => 5,
            'longest_streak' => 5,
            'last_review_date' => now($timezone)->subDays(3)->toDateString(),
        ]);

        // A lesson ended the day before yesterday and was never reviewed that day.
        $this->makeLesson([
            'starts_at' => now()->subDays(2)->subHour(),
            'ends_at' => now()->subDays(2),
            'status' => LessonStatus::AwaitingReview,
        ]);

        $this->actAsOrg()->postJson('/lessons/api/lessons/'.$this->makeLesson()->uuid.'/confirm')->assertOk();

        $streak = $this->streakRow();
        $this->assertSame(1, $streak->current_streak);
        $this->assertSame(5, $streak->longest_streak);
    }

    public function test_empty_days_are_a_free_pass(): void
    {
        $timezone = config('riding-lessons.timezone');
        ReviewStreak::create([
            'organization_id' => $this->org->id,
            'current_streak' => 5,
            'longest_streak' => 5,
            'last_review_date' => now($timezone)->subDays(3)->toDateString(),
        ]);

        // No lessons ended in between — the gap doesn't break the streak.
        $this->actAsOrg()->postJson('/lessons/api/lessons/'.$this->makeLesson()->uuid.'/confirm')->assertOk();

        $this->assertSame(6, $this->streakRow()->current_streak);
    }

    public function test_today_endpoint_reports_streak(): void
    {
        $response = $this->actAsOrg()->getJson('/lessons/api/today');

        $response->assertOk();
        $response->assertJsonPath('streak.current', 0);
        $response->assertJsonPath('streak.reviewed_today', false);

        $this->actAsOrg()->postJson('/lessons/api/lessons/'.$this->makeLesson()->uuid.'/confirm')->assertOk();

        $this->actAsOrg()->getJson('/lessons/api/today')
            ->assertJsonPath('streak.current', 1)
            ->assertJsonPath('streak.reviewed_today', true);
    }

    public function test_stale_streak_shows_zero_when_lesson_day_missed(): void
    {
        $timezone = config('riding-lessons.timezone');
        ReviewStreak::create([
            'organization_id' => $this->org->id,
            'current_streak' => 4,
            'longest_streak' => 4,
            'last_review_date' => now($timezone)->subDays(2)->toDateString(),
        ]);

        // Lesson ended yesterday, never reviewed → current streak reads 0.
        $this->makeLesson([
            'starts_at' => now()->subDay()->subHour(),
            'ends_at' => now()->subDay(),
        ]);

        $current = app(StreakService::class)->current($this->org->id);
        $this->assertSame(0, $current['current']);
        $this->assertSame(4, $current['longest']);
    }
}
