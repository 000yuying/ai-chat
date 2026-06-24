<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class MessageRejected
{
    use Dispatchable;

    public function __construct(
        public readonly string  $projectId,
        public readonly string  $reason,   // 'out_of_scope' | 'rag_rejection' | 'content_filter' | 'output_sanitized'
        public readonly ?float  $ragScore = null,
    ) {}
}
