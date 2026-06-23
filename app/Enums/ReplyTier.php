<?php

declare(strict_types=1);

namespace App\Enums;

enum ReplyTier
{
    case High;
    case Uncertain;
    case Rejection;

    public static function classify(?float $score, float $highThreshold, float $uncertainThreshold): self
    {
        if ($score === null || $score < $uncertainThreshold) {
            return self::Rejection;
        }

        if ($score >= $highThreshold) {
            return self::High;
        }

        return self::Uncertain;
    }
}
