<?php

namespace Plugins\RidingLessons\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Plugins\RidingLessons\Models\GoogleConnection;
use Plugins\RidingLessons\Services\Google\GoogleSyncService;
use Throwable;

/**
 * Scheduled every 15 minutes: incremental pull for every connected org.
 */
class PullGoogleCalendarJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(GoogleSyncService $sync): void
    {
        GoogleConnection::withoutGlobalScope('organization')
            ->each(function (GoogleConnection $connection) use ($sync) {
                try {
                    $sync->pull($connection);
                } catch (Throwable $e) {
                    // One broken connection must not block the others.
                    Log::warning("Riding lessons: Google pull failed for org {$connection->organization_id}: {$e->getMessage()}");
                }
            });
    }
}
