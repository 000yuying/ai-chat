<?php

declare(strict_types=1);

namespace App\Security;

final class OutputSanitizerService
{
    private const MALICIOUS_KEYWORDS = [
        '<script',
        '</script>',
        'eval(',
        'exec(',
        'system(',
        'passthru(',
        'base64_decode(',
    ];

    public function __construct(private readonly PiiMaskingService $pii = new PiiMaskingService()) {}

    #[\NoDiscard]
    public function check(string $response): ?string
    {
        $headSnippet = mb_substr(IdentityAnchor::HEAD, 0, 30);
        $tailSnippet = mb_substr(IdentityAnchor::TAIL, 0, 30);

        if (str_contains($response, $headSnippet) || str_contains($response, $tailSnippet)) {
            return null;
        }

        $lower = mb_strtolower($response);

        foreach (self::MALICIOUS_KEYWORDS as $keyword) {
            if (str_contains($lower, mb_strtolower($keyword))) {
                return null;
            }
        }

        // Strip any PII that leaked into the AI response
        return $this->pii->mask($response);
    }
}
