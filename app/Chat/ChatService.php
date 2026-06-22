<?php

declare(strict_types=1);

namespace App\Chat;

use App\Enums\MessageRole;
use App\Exceptions\ChatException;
use App\Models\Conversation;
use App\Models\Project;
use App\Security\IntentGuardService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatService
{
    private const MODEL = 'gpt-4o-mini';

    public function __construct(
        private readonly Project $project,
        private readonly ?IntentGuardService $intentGuard = null,
    ) {}

    #[\NoDiscard]
    public function send(Conversation $conversation, string $userMessage): string
    {
        if (
            $this->project->openai_api_key === null || $this->project->openai_api_key === ''
            || $this->project->constitution === null || $this->project->constitution === ''
            || $this->project->domain_scope === null || $this->project->domain_scope === ''
            || $this->project->rejection_tone === null || $this->project->rejection_tone === ''
        ) {
            throw ChatException::notConfigured();
        }

        $guard = $this->intentGuard ?? new IntentGuardService($this->project);

        if (! $guard->isInScope($userMessage)) {
            $conversation->messages()->create([
                'role'    => MessageRole::User,
                'content' => $userMessage,
            ]);

            $rejection = (string) $this->project->rejection_tone;

            $conversation->messages()->create([
                'role'    => MessageRole::Assistant,
                'content' => $rejection,
            ]);

            Log::info('chat.rejected', ['project_id' => $this->project->id]);

            return $rejection;
        }

        $conversation->messages()->create([
            'role'    => MessageRole::User,
            'content' => $userMessage,
        ]);

        $payloadMessages = $this->buildMessages($conversation);

        $response = Http::withToken((string) $this->project->openai_api_key)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model'    => self::MODEL,
                'messages' => $payloadMessages,
            ]);

        if ($response->failed()) {
            throw ChatException::upstreamFailed();
        }

        $data = $response->json();

        if (! isset($data['choices'][0]['message']['content'])) {
            throw ChatException::upstreamFailed();
        }

        $reply = (string) $data['choices'][0]['message']['content'];
        $usage = $data['usage'] ?? null;

        $conversation->messages()->create([
            'role'    => MessageRole::Assistant,
            'content' => $reply,
            'usage'   => $usage,
        ]);

        Log::info('chat.usage', [
            'project_id' => $this->project->id,
            'model'      => self::MODEL,
            'usage'      => $usage ?? [],
        ]);

        return $reply;
    }

    /**
     * 組 OpenAI messages 陣列：system constitution + 對話歷史。
     *
     * @return array<int, array{role: string, content: string}>
     */
    private function buildMessages(Conversation $conversation): array
    {
        $messages = [
            ['role' => MessageRole::System->value, 'content' => (string) $this->project->constitution],
        ];

        $history = $conversation->messages()->orderBy('created_at')->get();

        foreach ($history as $message) {
            $messages[] = [
                'role'    => $message->role->value,
                'content' => (string) $message->content,
            ];
        }

        return $messages;
    }
}
