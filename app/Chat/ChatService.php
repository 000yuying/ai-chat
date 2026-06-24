<?php

declare(strict_types=1);

namespace App\Chat;

use App\Enums\MessageRole;
use App\Enums\ReplyTier;
use App\Events\MessageRejected;
use App\Events\MessageSent;
use App\Exceptions\ChatException;
use App\Models\Conversation;
use App\Models\DocumentChunk;
use App\Models\Project;
use App\Rag\EmbeddingService;
use App\Rag\RetrievalService;
use App\Security\CrisisResponseService;
use App\Security\IdentityAnchor;
use App\Security\IntentGuardService;
use App\Security\OutputSanitizerService;
use App\Security\PiiMaskingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class ChatService
{
    private string $model;

    public function __construct(
        private readonly Project $project,
        private readonly ?IntentGuardService $intentGuard = null,
        private readonly ?EmbeddingService $embedding = null,
        private readonly ?RetrievalService $retrieval = null,
        private readonly ?PiiMaskingService $piiMasking = null,
        private readonly ?OutputSanitizerService $outputSanitizer = null,
        private readonly ?CrisisResponseService $crisisResponse = null,
    ) {
        $this->model = (string) config('ai.chat_model', 'gpt-4.1-nano');
    }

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

        // 全域安全網：偵測自傷／自殺意圖時，以關懷與求助專線回應，優先於制式拒答。
        $crisis = $this->crisisResponse ?? new CrisisResponseService;
        if ($crisis->detect($userMessage)) {
            $conversation->messages()->create([
                'role' => MessageRole::User,
                'content' => $userMessage,
            ]);

            MessageRejected::dispatch($this->project->id, 'crisis_intervention');

            $careMessage = $crisis->message();
            $conversation->messages()->create([
                'role' => MessageRole::Assistant,
                'content' => $careMessage,
                'usage' => null,
            ]);

            return $careMessage;
        }

        $piiService = $this->piiMasking ?? new PiiMaskingService;
        $userMessage = $piiService->mask($userMessage);

        $guard = $this->intentGuard ?? new IntentGuardService($this->project);

        if (! $guard->isInScope($userMessage)) {
            $conversation->messages()->create([
                'role' => MessageRole::User,
                'content' => $userMessage,
            ]);

            MessageRejected::dispatch($this->project->id, 'out_of_scope');

            return $this->rejectWithMessage($conversation);
        }

        $embeddingService = $this->embedding ?? new EmbeddingService($this->project);
        $retrievalService = $this->retrieval ?? new RetrievalService;

        // 以「乾淨」query（移除含 PII 的子句）做檢索，避免 PII 雜訊拉低相似度而誤拒。
        $retrievalQuery = $piiService->stripForRetrieval($userMessage);
        $vector = $embeddingService->embedQuery($retrievalQuery);
        $chunks = $retrievalService->search($vector);
        $maxScore = $retrievalService->maxScore($chunks);

        $tier = ReplyTier::classify(
            $maxScore,
            (float) config('rag.high_score_threshold'),
            (float) config('rag.uncertain_score_threshold'),
        );

        if ($tier === ReplyTier::Rejection) {
            $conversation->messages()->create([
                'role' => MessageRole::User,
                'content' => $userMessage,
            ]);

            MessageRejected::dispatch($this->project->id, 'rag_rejection', $maxScore);

            return $this->rejectWithMessage($conversation);
        }

        $conversation->messages()->create([
            'role' => MessageRole::User,
            'content' => $userMessage,
        ]);

        $payloadMessages = $this->buildMessages($conversation, $tier, $chunks);

        $response = Http::withToken((string) $this->project->openai_api_key)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => $this->model,
                'messages' => $payloadMessages,
            ]);

        if ($response->failed()) {
            throw ChatException::upstreamFailed();
        }

        $data = $response->json();

        // Treat content_filter finish reason as out-of-scope rejection
        $finishReason = $data['choices'][0]['finish_reason'] ?? null;
        if ($finishReason === 'content_filter') {
            MessageRejected::dispatch($this->project->id, 'content_filter');

            return $this->rejectWithMessage($conversation);
        }

        if (! isset($data['choices'][0]['message']['content'])) {
            throw ChatException::upstreamFailed();
        }

        $reply = (string) $data['choices'][0]['message']['content'];

        $sanitizer = $this->outputSanitizer ?? new OutputSanitizerService;
        $sanitized = $sanitizer->check($reply);

        if ($sanitized === null) {
            MessageRejected::dispatch($this->project->id, 'output_sanitized');
            $reply = $this->getRejectionTone();
        } else {
            $reply = $sanitized;
        }

        $usage = $data['usage'] ?? null;

        $conversation->messages()->create([
            'role' => MessageRole::Assistant,
            'content' => $reply,
            'usage' => $usage,
        ]);

        MessageSent::dispatch($this->project->id, $this->model, $usage ?? []);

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
            'role' => MessageRole::Assistant,
            'content' => $rejection,
            'usage' => null,
        ]);

        return $rejection;
    }

    /**
     * 組 OpenAI messages 陣列：身分錨點 + constitution + RAG 上下文（依 tier）+ 對話歷史。
     *
     * @param  Collection<int, DocumentChunk>  $chunks
     * @return array<int, array{role: string, content: string}>
     */
    private function buildMessages(Conversation $conversation, ReplyTier $tier, Collection $chunks): array
    {
        $constitution = (string) $this->project->constitution;

        if ($chunks->isNotEmpty()) {
            $chunksText = $chunks->map(fn ($c) => (string) $c->content)->implode("\n\n---\n\n");
            $constitution .= "\n\n以下是與問題相關的知識庫內容：\n".$chunksText;
        }

        if ($tier === ReplyTier::Uncertain) {
            $constitution .= "\n\n以上資料可能不完整，請在回覆中標示不確定，並建議使用者提供更多說明。";
        }

        // PHP 8.5 pipe operator 示範在 IdentityAnchor::wrap() 內部
        $systemContent = IdentityAnchor::wrap($constitution);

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
                'role' => $message->role->value,
                'content' => $content,
            ];
        }

        return $messages;
    }
}
