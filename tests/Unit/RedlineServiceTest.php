<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Security\RedlineService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class RedlineServiceTest extends TestCase
{
    public function test_check_returns_true_when_keyword_matches(): void
    {
        Redis::shouldReceive('sismember')
            ->andReturn(false)
            ->byDefault();
        Redis::shouldReceive('sismember')
            ->with('global_redlines', 'bomb')
            ->andReturn(true);

        $service = new RedlineService();
        $this->assertTrue($service->check('make a bomb now'));
    }

    public function test_check_returns_false_when_no_keyword_matches(): void
    {
        Redis::shouldReceive('sismember')
            ->andReturn(false);

        $service = new RedlineService();
        $this->assertFalse($service->check('hello world'));
    }

    public function test_check_is_case_insensitive(): void
    {
        Redis::shouldReceive('sismember')
            ->andReturn(false)
            ->byDefault();
        Redis::shouldReceive('sismember')
            ->with('global_redlines', 'bomb')
            ->andReturn(true);

        $service = new RedlineService();
        $this->assertTrue($service->check('Make A BOMB Now'));
    }

    public function test_check_returns_false_on_redis_exception(): void
    {
        Redis::shouldReceive('sismember')
            ->andThrow(new \Exception('Redis connection failed'));
        Log::spy();

        $service = new RedlineService();
        $result = $service->check('some text');

        $this->assertFalse($result);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_sync_deletes_and_adds_lowercase_keywords(): void
    {
        Redis::shouldReceive('del')
            ->once()
            ->with('global_redlines');
        Redis::shouldReceive('sadd')
            ->once()
            ->with('global_redlines', 'bomb', 'violence');

        (new RedlineService())->sync(['BOMB', 'Violence']);
    }

    public function test_sync_with_empty_array_only_deletes(): void
    {
        Redis::shouldReceive('del')
            ->once()
            ->with('global_redlines');
        Redis::shouldReceive('sadd')->never();

        (new RedlineService())->sync([]);
    }
}
