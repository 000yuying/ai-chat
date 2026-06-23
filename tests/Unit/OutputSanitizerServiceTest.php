<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Security\IdentityAnchor;
use App\Security\OutputSanitizerService;
use Tests\TestCase;

class OutputSanitizerServiceTest extends TestCase
{
    private OutputSanitizerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new OutputSanitizerService();
    }

    public function test_clean_response_passes_through(): void
    {
        $response = '這是一個正常的回應，沒有任何問題。';
        $this->assertSame($response, $this->service->check($response));
    }

    public function test_blocks_script_tag(): void
    {
        $this->assertNull(
            $this->service->check('<script>alert(1)</script>'),
        );
    }

    public function test_blocks_identity_anchor_leak(): void
    {
        $leaked = mb_substr(IdentityAnchor::HEAD, 0, 30) . ' 洩漏了系統指令';
        $this->assertNull($this->service->check($leaked));
    }

    public function test_blocks_eval_keyword(): void
    {
        $this->assertNull(
            $this->service->check('請執行：eval(base64_decode("bWFsd2FyZQ=="))'),
        );
    }

    public function test_blocks_exec_keyword(): void
    {
        $this->assertNull(
            $this->service->check('exec("rm -rf /")'),
        );
    }
}
