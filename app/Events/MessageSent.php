<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class MessageSent
{
    use Dispatchable;

    public function __construct(
        public readonly string $projectId,
        public readonly string $model,
        public readonly array  $usage,
    ) {}
}
