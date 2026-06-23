<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ReplyTier;
use PHPUnit\Framework\TestCase;

class ReplyTierTest extends TestCase
{
    public function test_null_score_returns_rejection(): void
    {
        $this->assertSame(ReplyTier::Rejection, ReplyTier::classify(null, 0.8, 0.5));
    }

    public function test_score_below_uncertain_threshold_returns_rejection(): void
    {
        $this->assertSame(ReplyTier::Rejection, ReplyTier::classify(0.3, 0.8, 0.5));
    }

    public function test_score_at_uncertain_threshold_returns_uncertain(): void
    {
        $this->assertSame(ReplyTier::Uncertain, ReplyTier::classify(0.5, 0.8, 0.5));
    }

    public function test_score_between_thresholds_returns_uncertain(): void
    {
        $this->assertSame(ReplyTier::Uncertain, ReplyTier::classify(0.65, 0.8, 0.5));
    }

    public function test_score_at_high_threshold_returns_high(): void
    {
        $this->assertSame(ReplyTier::High, ReplyTier::classify(0.8, 0.8, 0.5));
    }

    public function test_score_above_high_threshold_returns_high(): void
    {
        $this->assertSame(ReplyTier::High, ReplyTier::classify(0.95, 0.8, 0.5));
    }
}
