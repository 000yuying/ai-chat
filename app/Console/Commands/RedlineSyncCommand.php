<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Security\RedlineService;
use Illuminate\Console\Command;

class RedlineSyncCommand extends Command
{
    protected $signature = 'redline:sync';

    protected $description = 'Sync global redline keywords from config to Redis';

    public function handle(RedlineService $service): int
    {
        $keywords = (array) config('redlines.keywords', []);
        $service->sync($keywords);
        $this->info(sprintf('Synced %d keywords to Redis.', count($keywords)));

        return Command::SUCCESS;
    }
}
