<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Security\PiiMaskingService;
use Tests\TestCase;

class PiiMaskingServiceTest extends TestCase
{
    private PiiMaskingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PiiMaskingService();
    }

    public function test_masks_taiwan_id_number(): void
    {
        $this->assertSame(
            '我的身分證是 [身分證]',
            $this->service->mask('我的身分證是 A123456789'),
        );
    }

    public function test_masks_mobile_number(): void
    {
        $this->assertSame(
            '電話 [手機] 請聯絡',
            $this->service->mask('電話 0912345678 請聯絡'),
        );
    }

    public function test_masks_credit_card(): void
    {
        $this->assertSame(
            '卡號 [信用卡]',
            $this->service->mask('卡號 1234 5678 9012 3456'),
        );
    }

    public function test_masks_email(): void
    {
        $this->assertSame(
            '信箱 [Email] 請回覆',
            $this->service->mask('信箱 user@example.com 請回覆'),
        );
    }

    public function test_masks_birthday(): void
    {
        $this->assertSame(
            '生日 [生日]',
            $this->service->mask('生日 1990-01-15'),
        );
    }

    public function test_masks_passport_number(): void
    {
        $this->assertSame(
            '護照 [護照]',
            $this->service->mask('護照 AB1234567'),
        );
    }

    public function test_text_without_pii_passes_through_unchanged(): void
    {
        $text = '這段文字沒有任何敏感資訊。';
        $this->assertSame($text, $this->service->mask($text));
    }
}
