<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Security\RedlineService;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class RedlineSyncCommandTest extends TestCase
{
    public function test_sync_command_reads_config_and_syncs_to_redis(): void
    {
        config(['redlines.keywords' => ['bomb', 'violence']]);

        Redis::shouldReceive('del')->once()->with('global_redlines');
        Redis::shouldReceive('sadd')
            ->once()
            ->with('global_redlines', 'bomb', 'violence');

        $this->artisan('redline:sync')
            ->expectsOutput('Synced 2 keywords to Redis.')
            ->assertExitCode(0);
    }

    public function test_sync_command_with_empty_config(): void
    {
        config(['redlines.keywords' => []]);

        Redis::shouldReceive('del')->once()->with('global_redlines');
        Redis::shouldReceive('sadd')->never();

        $this->artisan('redline:sync')
            ->expectsOutput('Synced 0 keywords to Redis.')
            ->assertExitCode(0);
    }
}
