<?php

declare(strict_types=1);

namespace App\Security;

final class PiiMaskingService
{
    /** @var array<string, string> */
    private const PATTERNS = [
        '/[A-Z][12]\d{8}/'                                            => '[身分證]',
        '/09\d{8}/'                                                    => '[手機]',
        '/\d{4}[- ]?\d{4}[- ]?\d{4}[- ]?\d{4}/'                      => '[信用卡]',
        '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/'        => '[Email]',
        '/\d{4}[-\/]\d{2}[-\/]\d{2}/'                                 => '[生日]',
        '/[A-Z]{1,2}\d{7,9}/'                                         => '[護照]',
    ];

    #[\NoDiscard]
    public function mask(string $text): string
    {
        return preg_replace(
            array_keys(self::PATTERNS),
            array_values(self::PATTERNS),
            $text,
        ) ?? $text;
    }
}
