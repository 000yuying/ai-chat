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
        if (trim($text) === '') {
            return false;
        }

        try {
            $keywords = Redis::smembers(self::REDIS_KEY);
            $lowerText = mb_strtolower($text);

            foreach ($keywords as $keyword) {
                if (str_contains($lowerText, mb_strtolower($keyword))) {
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
