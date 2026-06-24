<?php

declare(strict_types=1);

namespace App\Chat;

use App\Enums\MessageRole;
use App\Enums\ReplyTier;
use App\Exceptions\ChatException;
use App\Models\Conversation;
use App\Models\Project;
use App\Rag\EmbeddingService;
use App\Rag\RetrievalService;
use App\Security\IdentityAnchor;
use App\Security\IntentGuardService;
use App\Security\OutputSanitizerService;
use App\Security\PiiMaskingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatService
{
    private const MODEL = 'gpt-4o-mini';

    public function __construct(
        private readonly Project $project,
        private readonly ?IntentGuardService $intentGuard = null,
        private readonly ?EmbeddingService $embedding = null,
        private readonly ?RetrievalService $retrieval = null,
        private readonly ?PiiMaskingService $piiMasking = null,
        private readonly ?OutputSanitizerService $outputSanitizer = null,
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

        $piiService = $this->piiMasking ?? new PiiMaskingService();
        $userMessage = $piiService->mask($userMessage);

        $guard = $this->intentGuard ?? new IntentGuardService($this->project);

        if (! $guard->isInScope($userMessage)) {
            $conversation->messages()->create([
                'role'    => MessageRole::User,
                'content' => $userMessage,
            ]);

            Log::info('chat.rejected', ['project_id' => $this->project->id]);

            return $this->rejectWithMessage($conversation);
        }

        $embeddingService = $this->embedding ?? new EmbeddingService($this->project);
        $retrievalService = $this->retrieval ?? new RetrievalService();

        $vector  = $embeddingService->embedQuery($userMessage);
        $chunks  = $retrievalService->search($vector);
        $maxScore = $retrievalService->maxScore($chunks);

        $tier = ReplyTier::classify(
            $maxScore,
            (float) config('rag.high_score_threshold'),
            (float) config('rag.uncertain_score_threshold'),
        );

        if ($tier === ReplyTier::Rejection) {
            $conversation->messages()->create([
                'role'    => MessageRole::User,
                'content' => $userMessage,
            ]);

            Log::info('chat.rag_rejected', [
                'project_id' => $this->project->id,
                'max_score'  => $maxScore,
            ]);

            return $this->rejectWithMessage($conversation);
        }

        $conversation->messages()->create([
            'role'    => MessageRole::User,
            'content' => $userMessage,
        ]);

        $payloadMessages = $this->buildMessages($conversation, $tier, $chunks);

        $response = Http::withToken((string) $this->project->openai_api_key)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model'    => self::MODEL,
                'messages' => $payloadMessages,
            ]);

        if ($response->failed()) {
            throw ChatException::upstreamFailed();
        }

        $data = $response->json();

        // Treat content_filter finish reason as out-of-scope rejection
        $finishReason = $data['choices'][0]['finish_reason'] ?? null;
        if ($finishReason === 'content_filter') {
            Log::warning('chat.content_filter', ['project_id' => $this->project->id]);

            return $this->rejectWithMessage($conversation);
        }

        if (! isset($data['choices'][0]['message']['content'])) {
            throw ChatException::upstreamFailed();
        }

        $reply = (string) $data['choices'][0]['message']['content'];

        $sanitizer = $this->outputSanitizer ?? new OutputSanitizerService();
        $sanitized = $sanitizer->check($reply);

        if ($sanitized === null) {
            Log::warning('chat.output_sanitized', ['project_id' => $this->project->id]);
            $reply = $this->getRejectionTone();
        } else {
            $reply = $sanitized;
        }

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

    private function getRejectionTone(): string
    {
        return (string) $this->project->rejection_tone ?: '很抱歉，此問題超出服務範疇，我無法為您提供相關回答。';
    }

    private function rejectWithMessage(Conversation $conversation): string
    {
        $rejection = $this->getRejectionTone();

        $conversation->messages()->create([
            'role'    => MessageRole::Assistant,
            'content' => $rejection,
            'usage'   => null,
        ]);

        return $rejection;
    }

    /**
     * 組 OpenAI messages 陣列：身分錨點 + constitution + RAG 上下文（依 tier）+ 對話歷史。
     *
     * @param  Collection<int, \App\Models\DocumentChunk>  $chunks
     * @return array<int, array{role: string, content: string}>
     */
    private function buildMessages(Conversation $conversation, ReplyTier $tier, Collection $chunks): array
    {
        $systemContent = IdentityAnchor::HEAD . (string) $this->project->constitution;

        if ($chunks->isNotEmpty()) {
            $chunksText    = $chunks->map(fn ($c) => (string) $c->content)->implode("\n\n---\n\n");
            $systemContent .= "\n\n以下是與問題相關的知識庫內容：\n" . $chunksText;
        }

        if ($tier === ReplyTier::Uncertain) {
            $systemContent .= "\n\n以上資料可能不完整，請在回覆中標示不確定，並建議使用者提供更多說明。";
        }

        $systemContent .= IdentityAnchor::TAIL;

        $messages = [
            ['role' => MessageRole::System->value, 'content' => $systemContent],
        ];

        $history = $conversation->messages()->orderBy('created_at')->get();

        foreach ($history as $message) {
            $content = (string) $message->content;

            if ($message->role === MessageRole::User) {
                $content = str_ireplace(['<user_input>', '</user_input>'], '', $content);
                $content = "<user_input>{$content}</user_input>";
            }

            $messages[] = [
                'role'    => $message->role->value,
                'content' => $content,
            ];
        }

        return $messages;
    }
}
