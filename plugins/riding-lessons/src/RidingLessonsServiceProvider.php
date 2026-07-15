<?php

namespace Plugins\RidingLessons;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Plugins\RidingLessons\Jobs\MarkElapsedLessonsJob;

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

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->job(new MarkElapsedLessonsJob)->everyThirtyMinutes();
        });
    }
}
