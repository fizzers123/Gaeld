<?php

namespace Plugins\RidingLessons;

use App\Support\PluginNav;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Plugins\RidingLessons\Commands\VapidKeysCommand;
use Plugins\RidingLessons\Jobs\MarkElapsedLessonsJob;
use Plugins\RidingLessons\Jobs\PullGoogleCalendarJob;
use Plugins\RidingLessons\Jobs\SendDailyReminderJob;
use Plugins\RidingLessons\Models\Lesson;
use Plugins\RidingLessons\Observers\LessonObserver;

class RidingLessonsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/riding-lessons.php', 'riding-lessons');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadMigrationsFrom(__DIR__.'/../migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'riding-lessons');

        PluginNav::add('Reitstunde', '/lessons/app', '🐴');

        Lesson::observe(LessonObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([VapidKeysCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->job(new MarkElapsedLessonsJob)->everyThirtyMinutes();
            $schedule->job(new SendDailyReminderJob)
                ->dailyAt('19:00')
                ->timezone(config('riding-lessons.timezone'));
            $schedule->job(new PullGoogleCalendarJob)->everyFifteenMinutes();
        });
    }
}
