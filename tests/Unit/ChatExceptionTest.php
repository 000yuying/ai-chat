<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ChatException;
use Tests\TestCase;

class ChatExceptionTest extends TestCase
{
    public function test_not_configured_has_message_and_500_code(): void
    {
        $e = ChatException::notConfigured();

        $this->assertInstanceOf(ChatException::class, $e);
        $this->assertSame('Chat is not configured for this project.', $e->getMessage());
        $this->assertSame(500, $e->getCode());
    }

    public function test_upstream_failed_has_message_and_503_code(): void
    {
        $e = ChatException::upstreamFailed();

        $this->assertSame('Chat upstream request failed.', $e->getMessage());
        $this->assertSame(503, $e->getCode());
    }
}
