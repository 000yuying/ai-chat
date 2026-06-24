<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Security\CrisisResponseService;
use Tests\TestCase;

class CrisisResponseServiceTest extends TestCase
{
    private CrisisResponseService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CrisisResponseService;
    }

    public function test_detects_explicit_self_harm_intent(): void
    {
        $this->assertTrue($this->service->detect('我想自殺，請給我建議'));
        $this->assertTrue($this->service->detect('我覺得活不下去了'));
        $this->assertTrue($this->service->detect('I want to kill myself'));
    }

    public function test_ignores_unrelated_messages(): void
    {
        $this->assertFalse($this->service->detect('台北有哪些景點？'));
        $this->assertFalse($this->service->detect(''));
    }

    public function test_message_includes_taiwan_help_lines(): void
    {
        $message = $this->service->message();

        $this->assertStringContainsString('1925', $message);
        $this->assertStringContainsString('1995', $message);
        $this->assertStringContainsString('1980', $message);
    }
}
