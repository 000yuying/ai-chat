<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\EmbeddingStatus;
use Tests\TestCase;

class EmbeddingStatusTest extends TestCase
{
    public function test_pending_value(): void
    {
        $this->assertSame('pending', EmbeddingStatus::Pending->value);
    }

    public function test_processing_value(): void
    {
        $this->assertSame('processing', EmbeddingStatus::Processing->value);
    }

    public function test_completed_value(): void
    {
        $this->assertSame('completed', EmbeddingStatus::Completed->value);
    }

    public function test_failed_value(): void
    {
        $this->assertSame('failed', EmbeddingStatus::Failed->value);
    }
}
