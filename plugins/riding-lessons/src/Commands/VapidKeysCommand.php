<?php

namespace Plugins\RidingLessons\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class VapidKeysCommand extends Command
{
    protected $signature = 'rl:vapid-keys';

    protected $description = 'Generate a VAPID key pair for riding-lessons web push';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->components->info('Add these to your .env, then clear the config cache:');
        $this->newLine();
        $this->line('RIDING_LESSONS_VAPID_PUBLIC='.$keys['publicKey']);
        $this->line('RIDING_LESSONS_VAPID_PRIVATE='.$keys['privateKey']);
        $this->line('RIDING_LESSONS_VAPID_SUBJECT=mailto:you@example.com');
        $this->newLine();

        return self::SUCCESS;
    }
}
