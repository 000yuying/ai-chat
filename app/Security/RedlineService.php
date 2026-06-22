<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class RedlineService
{
    private const REDIS_KEY = 'global_redlines';

    public function check(string $text): bool
    {
        $words = preg_split('/\s+/', trim(strtolower($text)), -1, PREG_SPLIT_NO_EMPTY);

        if (empty($words)) {
            return false;
        }

        try {
            foreach ($words as $word) {
                if (Redis::sismember(self::REDIS_KEY, $word)) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('RedlineService: Redis check failed, failing open.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        return false;
    }

    public function sync(array $keywords): void
    {
        try {
            Redis::del(self::REDIS_KEY);

            if (empty($keywords)) {
                return;
            }

            $lowercased = array_map('strtolower', $keywords);
            Redis::sadd(self::REDIS_KEY, ...$lowercased);
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                'RedlineService: Failed to sync keywords to Redis: ' . $e->getMessage(),
                0,
                $e,
            );
        }
    }
}
