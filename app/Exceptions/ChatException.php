<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class ChatException extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self('Chat is not configured for this project.', 500);
    }

    public static function upstreamFailed(): self
    {
        return new self('Chat upstream request failed.', 503);
    }
}
