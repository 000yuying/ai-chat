<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\MessageRejected;
use App\Events\MessageSent;
use Illuminate\Support\Facades\Log;

final class LogChatEventListener
{
    public function handleSent(MessageSent $event): void
    {
        Log::info('chat.usage', [
            'project_id' => $event->projectId,
            'model'      => $event->model,
            'usage'      => $event->usage,
        ]);
    }

    public function handleRejected(MessageRejected $event): void
    {
        Log::info('chat.rejected', array_filter([
            'project_id' => $event->projectId,
            'reason'     => $event->reason,
            'rag_score'  => $event->ragScore,
        ], fn ($v) => $v !== null));
    }
}
