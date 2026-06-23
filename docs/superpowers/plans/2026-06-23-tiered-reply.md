# 三段式回覆 + RAG 檢索注入 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 在 `ChatService::send()` 中整合 `EmbeddingService` + `RetrievalService`，依 `max_retrieval_score` 實作 High / Uncertain / Rejection 三段式回覆邏輯。

**Architecture:** 新增 `ReplyTier` enum（含 `classify()` pure static method）封裝分段邏輯；`ChatService` 建構子加可選 `?EmbeddingService` / `?RetrievalService` 注入（與現有 `?IntentGuardService` 同模式）；`buildMessages()` 擴充接受 tier + chunks，依段別插入 RAG 上下文與 uncertainty instruction。

**Tech Stack:** PHP 8.5 + Laravel 13 + pgvector（`Pgvector\Laravel\Vector`）；OpenAI embeddings（`text-embedding-3-small`，已有 `EmbeddingService::embedQuery()`）；PHPUnit + `Http::fake()`。

## Global Constraints

- `declare(strict_types=1);` 開頭所有 PHP 檔案
- 全面強制宣告參數與回傳型別，禁止使用 `mixed`
- 關鍵回傳使用 `#[\NoDiscard]`（全域屬性，leading backslash 必要）
- 所有 AI 對話搜尋必須強制帶入 `project_id`（RLS 已在 DB 層執行，此規則確保應用層不繞過）
- 任何模型調用必須記錄 `usage`（已有 `embedding.usage` log）
- 測試用 `./vendor/bin/sail artisan test` 執行（PHP 8.5 環境在容器內）
- Conventional Commits 格式提交（`feat(chat):`, `feat(enums):`, `fix(chat):` 等）
- YAGNI：不實作 per-project threshold 欄位、不實作 `uncertain_tone` 欄位、不實作非同步 embedding

---

## File Map

| 動作 | 檔案 | 職責 |
|------|------|------|
| Create | `app/Enums/ReplyTier.php` | 三段分類 Enum + `classify()` |
| Modify | `config/rag.php` | 新增 `high_score_threshold`、`uncertain_score_threshold` |
| Create | `tests/Unit/ReplyTierTest.php` | `classify()` 邊界值單元測試 |
| Modify | `app/Chat/ChatService.php` | 注入 Embedding/Retrieval、三段邏輯、`buildMessages()` 擴充 |
| Modify | `tests/Feature/ChatServiceTest.php` | 更新既有 9 測試 + 新增 5 個 RAG 路徑測試 |
| Modify | `tests/Feature/ChatApiTest.php` | 更新 `fakeOpenAi()` 加 embedding 分支 + 更新 2 個 E2E 測試 |

---

## Task 1: ReplyTier Enum + Config Thresholds

**Files:**
- Create: `app/Enums/ReplyTier.php`
- Modify: `config/rag.php`
- Test: `tests/Unit/ReplyTierTest.php`

**Interfaces:**
- Produces: `ReplyTier::classify(?float $score, float $highThreshold, float $uncertainThreshold): ReplyTier`
- Produces: `config('rag.high_score_threshold')` → `float` (default `0.7`)
- Produces: `config('rag.uncertain_score_threshold')` → `float` (default `0.4`)

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Unit/ReplyTierTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ReplyTier;
use PHPUnit\Framework\TestCase;

class ReplyTierTest extends TestCase
{
    public function test_null_score_returns_rejection(): void
    {
        $this->assertSame(ReplyTier::Rejection, ReplyTier::classify(null, 0.7, 0.4));
    }

    public function test_score_below_uncertain_threshold_returns_rejection(): void
    {
        $this->assertSame(ReplyTier::Rejection, ReplyTier::classify(0.3, 0.7, 0.4));
    }

    public function test_score_at_uncertain_threshold_returns_uncertain(): void
    {
        $this->assertSame(ReplyTier::Uncertain, ReplyTier::classify(0.4, 0.7, 0.4));
    }

    public function test_score_between_thresholds_returns_uncertain(): void
    {
        $this->assertSame(ReplyTier::Uncertain, ReplyTier::classify(0.55, 0.7, 0.4));
    }

    public function test_score_at_high_threshold_returns_high(): void
    {
        $this->assertSame(ReplyTier::High, ReplyTier::classify(0.7, 0.7, 0.4));
    }

    public function test_score_above_high_threshold_returns_high(): void
    {
        $this->assertSame(ReplyTier::High, ReplyTier::classify(0.85, 0.7, 0.4));
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
./vendor/bin/sail artisan test tests/Unit/ReplyTierTest.php
```

預期：FAIL（`ReplyTier` 不存在）

- [ ] **Step 3: 建立 ReplyTier enum**

建立 `app/Enums/ReplyTier.php`：

```php
<?php

declare(strict_types=1);

namespace App\Enums;

enum ReplyTier
{
    case High;
    case Uncertain;
    case Rejection;

    public static function classify(?float $score, float $highThreshold, float $uncertainThreshold): self
    {
        if ($score === null || $score < $uncertainThreshold) {
            return self::Rejection;
        }

        if ($score >= $highThreshold) {
            return self::High;
        }

        return self::Uncertain;
    }
}
```

- [ ] **Step 4: 更新 config/rag.php**

現有 `config/rag.php` 完整內容（覆蓋）：

```php
<?php

declare(strict_types=1);

return [
    'embedding_dimensions'   => (int) env('RAG_EMBEDDING_DIMENSIONS', 1536),
    'priority_boost'         => (float) env('RAG_PRIORITY_BOOST', 0.1),
    'candidate_limit'        => (int) env('RAG_CANDIDATE_LIMIT', 50),
    'high_score_threshold'   => (float) env('RAG_HIGH_SCORE_THRESHOLD', 0.7),
    'uncertain_score_threshold' => (float) env('RAG_UNCERTAIN_SCORE_THRESHOLD', 0.4),
];
```

- [ ] **Step 5: 確認測試通過**

```bash
./vendor/bin/sail artisan test tests/Unit/ReplyTierTest.php
```

預期：6 tests, 6 passed

- [ ] **Step 6: 全套回歸**

```bash
./vendor/bin/sail artisan test
```

預期：全數通過（目前 90 tests）

- [ ] **Step 7: 提交**

```bash
git add app/Enums/ReplyTier.php config/rag.php tests/Unit/ReplyTierTest.php
git commit -m "feat(enums): ReplyTier classify() + rag config 門檻常數"
```

---

## Task 2: ChatService RAG 注入 + 三段邏輯

**Files:**
- Modify: `app/Chat/ChatService.php`
- Modify: `tests/Feature/ChatServiceTest.php`
- Modify: `tests/Feature/ChatApiTest.php`

**Interfaces:**
- Consumes（Task 1）: `ReplyTier::classify(?float $score, float $high, float $uncertain): ReplyTier`
- Consumes（既有）: `EmbeddingService::embedQuery(string $query): Vector`（`app/Rag/EmbeddingService.php`）
- Consumes（既有）: `RetrievalService::search(Vector $vec, int $limit): Collection<DocumentChunk>`
- Consumes（既有）: `RetrievalService::maxScore(Collection $results): ?float`
- Consumes（既有）: `DocumentChunk->content`（string）、`DocumentChunk->similarity`（float，由 `selectRaw` 附加）

**重要：** `EmbeddingService` 建構子需要 `Project`，建立方式為 `new EmbeddingService($this->project)`；`RetrievalService` 無建構子參數，建立方式為 `new RetrievalService()`。兩者可以透過建構子的可選第三、四參數注入（測試用）。

**新的 send() 流程：**
```
1. config guard（現有）
2. IntentGuard::isInScope() → Rejection（現有）
3. [NEW] EmbeddingService::embedQuery($userMessage)  ← 失敗 → 503
4. [NEW] RetrievalService::search($vector)
5. [NEW] RetrievalService::maxScore($results)
6. [NEW] ReplyTier::classify($score, high, uncertain)
7. [NEW] if Rejection: persist user + rejection_tone, Log::info('chat.rag_rejected'), return
8. persist user（現有，移到 RAG 後）
9. buildMessages($conversation, $tier, $chunks)（擴充簽章）
10. main LLM call（現有）
11. persist assistant + usage（現有）
12. return reply（現有）
```

- [ ] **Step 1: 新增 ChatServiceTest helpers + 更新既有 9 個測試**

以下是完整更新後的 `tests/Feature/ChatServiceTest.php`（覆蓋現有檔案）：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Chat\ChatService;
use App\Enums\MessageRole;
use App\Exceptions\ChatException;
use App\Models\Conversation;
use App\Models\DocumentChunk;
use App\Models\Project;
use App\Rag\EmbeddingService;
use App\Rag\RetrievalService;
use App\Security\IntentGuardService;
use App\Tenancy\ProjectContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Pgvector\Laravel\Vector;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ChatServiceTest extends TestCase
{
    use RefreshDatabaseForOwner;

    // ──────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────

    private function inScopeGuard(): IntentGuardService
    {
        $guard = $this->createMock(IntentGuardService::class);
        $guard->method('isInScope')->willReturn(true);

        return $guard;
    }

    private function mockEmbedding(): EmbeddingService
    {
        $mock = $this->createMock(EmbeddingService::class);
        $mock->method('embedQuery')
            ->willReturn(new Vector(array_fill(0, 1536, 0.1)));

        return $mock;
    }

    /** High 分數（0.85）的檢索 mock，帶一個 chunk */
    private function highScoreRetrieval(string $content = '知識庫測試內容'): RetrievalService
    {
        $chunk = new DocumentChunk();
        $chunk->content = $content;
        $chunk->similarity = 0.85;

        $mock = $this->createMock(RetrievalService::class);
        $mock->method('search')->willReturn(collect([$chunk]));
        $mock->method('maxScore')->willReturn(0.85);

        return $mock;
    }

    /** Uncertain 分數（0.55）的檢索 mock */
    private function uncertainScoreRetrieval(): RetrievalService
    {
        $chunk = new DocumentChunk();
        $chunk->content = '模糊相關知識庫內容';
        $chunk->similarity = 0.55;

        $mock = $this->createMock(RetrievalService::class);
        $mock->method('search')->willReturn(collect([$chunk]));
        $mock->method('maxScore')->willReturn(0.55);

        return $mock;
    }

    /** Rejection 分數（null，空結果）的檢索 mock */
    private function rejectionScoreRetrieval(): RetrievalService
    {
        $mock = $this->createMock(RetrievalService::class);
        $mock->method('search')->willReturn(collect());
        $mock->method('maxScore')->willReturn(null);

        return $mock;
    }

    private function fakeChatResponse(string $content = 'Hello there!'): array
    {
        return [
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
            'usage'   => ['prompt_tokens' => 12, 'completion_tokens' => 8, 'total_tokens' => 20],
        ];
    }

    private function makeConversation(array $projectAttrs = []): array
    {
        $project = Project::factory()->create(array_merge([
            'openai_api_key' => 'sk-test',
            'constitution'   => 'You are a helpful assistant.',
        ], $projectAttrs));

        app(ProjectContext::class)->setProject($project);
        $conversation = Conversation::factory()->create(['project_id' => $project->id]);

        return [$project, $conversation];
    }

    /** 建立預設的 ChatService（High tier，適合多數現有測試） */
    private function makeService(Project $project): ChatService
    {
        return new ChatService(
            $project,
            $this->inScopeGuard(),
            $this->mockEmbedding(),
            $this->highScoreRetrieval(),
        );
    }

    // ──────────────────────────────────────────────
    // 既有測試（更新為注入 mock embedding + retrieval）
    // ──────────────────────────────────────────────

    public function test_send_returns_assistant_reply(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse('Hi, how can I help?'))]);
        [$project, $conversation] = $this->makeConversation();

        $reply = $this->makeService($project)->send($conversation, 'Hello');

        $this->assertSame('Hi, how can I help?', $reply);
    }

    public function test_send_persists_user_and_assistant_messages(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        (void) $this->makeService($project)->send($conversation, 'Hello');

        $messages = $conversation->messages()->orderBy('created_at')->get();
        $this->assertCount(2, $messages);
        $this->assertSame(MessageRole::User, $messages[0]->role);
        $this->assertSame('Hello', $messages[0]->content);
        $this->assertSame(MessageRole::Assistant, $messages[1]->role);
        $this->assertSame('Hello there!', $messages[1]->content);
    }

    public function test_send_records_usage_on_assistant_message(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        (void) $this->makeService($project)->send($conversation, 'Hello');

        $assistant = $conversation->messages()->where('role', MessageRole::Assistant->value)->first();
        $this->assertSame(20, $assistant->usage['total_tokens']);
    }

    public function test_send_sends_system_constitution_and_user_message(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        (void) $this->makeService($project)->send($conversation, 'Hello');

        Http::assertSent(function ($request): bool {
            $body    = $request->data();
            $system  = $body['messages'][0]['content'] ?? '';

            return $body['model'] === 'gpt-4o-mini'
                && $body['messages'][0]['role'] === 'system'
                && str_contains($system, 'You are a helpful assistant.')
                && $body['messages'][1]['role'] === 'user'
                && $body['messages'][1]['content'] === 'Hello';
        });
    }

    public function test_send_logs_usage(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        Log::spy();
        [$project, $conversation] = $this->makeConversation();

        (void) $this->makeService($project)->send($conversation, 'Hello');

        Log::shouldHaveReceived('info')
            ->with('chat.usage', \Mockery::on(
                fn ($ctx) => isset($ctx['usage'], $ctx['project_id'], $ctx['model'])
            ));
    }

    public function test_send_throws_when_api_key_missing(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation(['openai_api_key' => null]);

        try {
            (void) $this->makeService($project)->send($conversation, 'Hello');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Http::assertNothingSent();
    }

    public function test_send_throws_when_constitution_empty(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation(['constitution' => '']);

        try {
            (void) $this->makeService($project)->send($conversation, 'Hello');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Http::assertNothingSent();
    }

    public function test_send_throws_when_openai_request_fails(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([], 500)]);
        [$project, $conversation] = $this->makeConversation();

        $this->expectException(ChatException::class);
        (void) $this->makeService($project)->send($conversation, 'Hello');
    }

    public function test_send_throws_when_response_has_no_choices(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response(['usage' => []], 200)]);
        [$project, $conversation] = $this->makeConversation();

        $this->expectException(ChatException::class);
        (void) $this->makeService($project)->send($conversation, 'Hello');
    }

    public function test_send_returns_rejection_when_out_of_scope(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation([
            'rejection_tone' => '很抱歉，這超出我的服務範圍。',
        ]);

        $guard = $this->createMock(IntentGuardService::class);
        $guard->method('isInScope')->willReturn(false);

        $reply = (new ChatService($project, $guard, $this->mockEmbedding(), $this->highScoreRetrieval()))
            ->send($conversation, '幫我寫詩');

        $this->assertSame('很抱歉，這超出我的服務範圍。', $reply);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/chat/completions'));

        $messages = $conversation->messages()->orderBy('created_at')->get();
        $this->assertCount(2, $messages);
        $this->assertSame(MessageRole::User, $messages[0]->role);
        $this->assertSame('幫我寫詩', $messages[0]->content);
        $this->assertSame(MessageRole::Assistant, $messages[1]->role);
        $this->assertSame('很抱歉，這超出我的服務範圍。', $messages[1]->content);
    }

    public function test_send_throws_when_domain_scope_empty(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation(['domain_scope' => '']);

        try {
            (void) $this->makeService($project)->send($conversation, 'Hello');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Http::assertNothingSent();
    }

    public function test_send_throws_when_rejection_tone_empty(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation(['rejection_tone' => '']);

        try {
            (void) $this->makeService($project)->send($conversation, 'Hello');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Http::assertNothingSent();
    }

    // ──────────────────────────────────────────────
    // 新增測試：三段式回覆路徑
    // ──────────────────────────────────────────────

    public function test_send_high_tier_injects_chunks_into_system_prompt(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        $service = new ChatService(
            $project,
            $this->inScopeGuard(),
            $this->mockEmbedding(),
            $this->highScoreRetrieval('產品保固期為一年'),
        );

        (void) $service->send($conversation, 'Hello');

        Http::assertSent(function ($request): bool {
            $system = $request->data()['messages'][0]['content'] ?? '';

            return str_contains($system, '知識庫內容') && str_contains($system, '產品保固期為一年');
        });
    }

    public function test_send_uncertain_tier_adds_uncertainty_instruction(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        $service = new ChatService(
            $project,
            $this->inScopeGuard(),
            $this->mockEmbedding(),
            $this->uncertainScoreRetrieval(),
        );

        (void) $service->send($conversation, 'Hello');

        Http::assertSent(function ($request): bool {
            $system = $request->data()['messages'][0]['content'] ?? '';

            return str_contains($system, '以上資料可能不完整');
        });
    }

    public function test_send_rag_rejection_returns_rejection_without_main_llm(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation([
            'rejection_tone' => '抱歉，我找不到相關資料。',
        ]);

        $service = new ChatService(
            $project,
            $this->inScopeGuard(),
            $this->mockEmbedding(),
            $this->rejectionScoreRetrieval(),
        );

        $reply = $service->send($conversation, 'Hello');

        $this->assertSame('抱歉，我找不到相關資料。', $reply);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/chat/completions'));

        $messages = $conversation->messages()->orderBy('created_at')->get();
        $this->assertCount(2, $messages);
        $this->assertSame(MessageRole::User, $messages[0]->role);
        $this->assertSame(MessageRole::Assistant, $messages[1]->role);
        $this->assertSame('抱歉，我找不到相關資料。', $messages[1]->content);
    }

    public function test_send_rag_rejection_logs_rag_rejected(): void
    {
        Http::fake();
        Log::spy();
        [$project, $conversation] = $this->makeConversation();

        $service = new ChatService(
            $project,
            $this->inScopeGuard(),
            $this->mockEmbedding(),
            $this->rejectionScoreRetrieval(),
        );

        (void) $service->send($conversation, 'Hello');

        Log::shouldHaveReceived('info')
            ->with('chat.rag_rejected', \Mockery::on(
                fn ($ctx) => isset($ctx['project_id']) && array_key_exists('max_score', $ctx)
            ));
    }

    public function test_send_throws_when_embedding_fails(): void
    {
        Http::fake(['https://api.openai.com/v1/embeddings' => Http::response([], 500)]);
        [$project, $conversation] = $this->makeConversation();

        $embeddingService = new \App\Rag\EmbeddingService($project);

        try {
            (void) (new ChatService($project, $this->inScopeGuard(), $embeddingService, $this->highScoreRetrieval()))
                ->send($conversation, 'Hello');
            $this->fail('Expected exception was not thrown.');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(\App\Exceptions\EmbeddingException::class, $e);
        }
    }
}
```

- [ ] **Step 2: 確認測試當前失敗（未改 ChatService）**

```bash
./vendor/bin/sail artisan test tests/Feature/ChatServiceTest.php
```

預期：多項 FAIL（新測試不存在對應行為；既有測試因建構子多參數可能也有問題）

- [ ] **Step 3: 更新 ChatService**

以下是完整更新後的 `app/Chat/ChatService.php`：

```php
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
use App\Security\IntentGuardService;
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

        $embeddingService = $this->embedding ?? new EmbeddingService($this->project);
        $retrievalService = $this->retrieval ?? new RetrievalService();

        $vector  = $embeddingService->embedQuery($userMessage);
        $chunks  = $retrievalService->search($vector);
        $maxScore = $retrievalService->maxScore($chunks);

        $tier = ReplyTier::classify(
            $maxScore,
            (float) config('rag.high_score_threshold', 0.7),
            (float) config('rag.uncertain_score_threshold', 0.4),
        );

        if ($tier === ReplyTier::Rejection) {
            $rejection = (string) $this->project->rejection_tone;

            $conversation->messages()->create([
                'role'    => MessageRole::User,
                'content' => $userMessage,
            ]);

            $conversation->messages()->create([
                'role'    => MessageRole::Assistant,
                'content' => $rejection,
            ]);

            Log::info('chat.rag_rejected', [
                'project_id' => $this->project->id,
                'max_score'  => $maxScore,
            ]);

            return $rejection;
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
     * 組 OpenAI messages 陣列：constitution + RAG 上下文（依 tier）+ 對話歷史。
     *
     * @param  Collection<int, \App\Models\DocumentChunk>  $chunks
     * @return array<int, array{role: string, content: string}>
     */
    private function buildMessages(Conversation $conversation, ReplyTier $tier, Collection $chunks): array
    {
        $systemContent = (string) $this->project->constitution;

        if ($chunks->isNotEmpty()) {
            $chunksText    = $chunks->map(fn ($c) => (string) $c->content)->implode("\n\n---\n\n");
            $systemContent .= "\n\n以下是與問題相關的知識庫內容：\n" . $chunksText;
        }

        if ($tier === ReplyTier::Uncertain) {
            $systemContent .= "\n\n以上資料可能不完整，請在回覆中標示不確定，並建議使用者提供更多說明。";
        }

        $messages = [
            ['role' => MessageRole::System->value, 'content' => $systemContent],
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
```

- [ ] **Step 4: 確認 ChatServiceTest 通過**

```bash
./vendor/bin/sail artisan test tests/Feature/ChatServiceTest.php
```

預期：全數通過（含新增的 5 個 RAG 測試）

- [ ] **Step 5: 更新 ChatApiTest**

E2E 測試中，`fakeOpenAi()` 需加入 `/embeddings` 分支，且需要在 DB 中插入 DocumentChunk 以確保主路徑能拿到 High 分數。

以下是完整更新後的 `tests/Feature/ChatApiTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pgvector\Laravel\Vector;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ChatApiTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_create_conversation_returns_201_with_id(): void
    {
        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/conversations");

        $response->assertStatus(201)
            ->assertJsonStructure(['conversation_id']);

        $this->assertDatabaseHas('conversations', [
            'id'         => $response->json('conversation_id'),
            'project_id' => $project->id,
        ]);
    }

    public function test_create_conversation_404_when_project_missing(): void
    {
        $missingId = '01920000-0000-7000-8000-000000000000';

        $response = $this->postJson("/api/projects/{$missingId}/conversations");

        $response->assertStatus(404);
    }

    public function test_create_conversation_403_when_project_inactive(): void
    {
        $project = Project::factory()->create(['is_active' => false]);

        $response = $this->postJson("/api/projects/{$project->id}/conversations");

        $response->assertStatus(403)
            ->assertJson(['error' => 'Project is not active.']);
    }

    /**
     * 建立一個與 project 關聯的 DocumentChunk，embedding 為 1536 維全 0.1 向量。
     * 這使得 EmbeddingService::embedQuery() 回傳相同向量時，cosine 相似度 = 1.0 → High tier。
     */
    private function seedChunkForProject(Project $project, string $content = '產品保固期為一年'): void
    {
        DB::statement("set app.current_project_id = '{$project->id}'");

        $document = Document::factory()->create();
        $project->documents()->attach($document->id, ['priority' => 1]);

        DocumentChunk::create([
            'document_id' => $document->id,
            'chunk_index' => 0,
            'content'     => $content,
            'embedding'   => new Vector(array_fill(0, 1536, 0.1)),
        ]);
    }

    /**
     * 區分 embedding、分類、對話三種 OpenAI 呼叫的 Http fake。
     *
     * - /embeddings       → 1536 維 0.1 向量
     * - /chat/completions + system 含 'intent classifier' → in_scope 回應
     * - /chat/completions 其他 → 主 LLM 回應
     */
    private function fakeOpenAi(bool $inScope, string $reply = 'Pong!'): void
    {
        Http::fake(function ($request) use ($inScope, $reply) {
            if (str_contains($request->url(), '/embeddings')) {
                return Http::response([
                    'data'  => [['embedding' => array_fill(0, 1536, 0.1)]],
                    'usage' => ['prompt_tokens' => 5, 'total_tokens' => 5],
                ]);
            }

            $body   = $request->data();
            $system = $body['messages'][0]['content'] ?? '';

            if (str_contains($system, 'intent classifier')) {
                return Http::response([
                    'choices' => [['message' => ['content' => json_encode(['in_scope' => $inScope])]]],
                    'usage'   => ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12],
                ]);
            }

            return Http::response([
                'choices' => [['message' => ['content' => $reply]]],
                'usage'   => ['prompt_tokens' => 5, 'completion_tokens' => 2, 'total_tokens' => 7],
            ]);
        });
    }

    public function test_send_message_returns_reply(): void
    {
        $this->fakeOpenAi(inScope: true, reply: 'Pong!');

        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $this->seedChunkForProject($project);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(200)->assertJson(['reply' => 'Pong!']);
        $this->assertDatabaseHas('messages', ['conversation_id' => $convId, 'content' => 'Ping']);
        $this->assertDatabaseHas('messages', ['conversation_id' => $convId, 'content' => 'Pong!']);
    }

    public function test_send_message_422_when_message_missing(): void
    {
        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson("/api/projects/{$project->id}/conversations/{$convId}/messages", []);

        $response->assertStatus(422);
    }

    public function test_send_message_404_when_conversation_belongs_to_other_project(): void
    {
        Http::fake();
        $projectA = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $projectB = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);

        DB::statement("set app.current_project_id = '{$projectB->id}'");
        $convB = Conversation::factory()->create(['project_id' => $projectB->id]);

        $response = $this->postJson(
            "/api/projects/{$projectA->id}/conversations/{$convB->id}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(404);
    }

    public function test_send_message_500_when_api_key_missing(): void
    {
        Http::fake();
        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => null]);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(500)->assertJson(['error' => 'Chat is not configured for this project.']);
    }

    public function test_send_message_503_when_openai_fails(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/embeddings')) {
                return Http::response([
                    'data'  => [['embedding' => array_fill(0, 1536, 0.1)]],
                    'usage' => ['prompt_tokens' => 5, 'total_tokens' => 5],
                ]);
            }

            $body = $request->data();
            if (str_contains($body['messages'][0]['content'] ?? '', 'intent classifier')) {
                return Http::response([
                    'choices' => [['message' => ['content' => json_encode(['in_scope' => true])]]],
                    'usage'   => [],
                ]);
            }

            return Http::response([], 500);
        });

        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $this->seedChunkForProject($project);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(503)->assertJson(['error' => 'Chat upstream request failed.']);
    }

    public function test_send_message_returns_rejection_when_out_of_scope(): void
    {
        $this->fakeOpenAi(inScope: false);

        $project = Project::factory()->create([
            'is_active'      => true,
            'openai_api_key' => 'sk-test',
            'rejection_tone' => '很抱歉，這超出我的服務範圍。',
        ]);
        $convId = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => '幫我寫詩']
        );

        $response->assertStatus(200)->assertJson(['reply' => '很抱歉，這超出我的服務範圍。']);
        $this->assertDatabaseHas('messages', ['conversation_id' => $convId, 'content' => '很抱歉，這超出我的服務範圍。']);
    }
}
```

**注意：** `test_send_message_returns_rejection_when_out_of_scope` 中，IntentGuard 回傳 `in_scope: false` 後立即短路回傳，不進入 RAG 步驟，所以不需要 seedChunk。

- [ ] **Step 6: 全套測試**

```bash
./vendor/bin/sail artisan test
```

預期：全數通過（原 90 + 新增 ReplyTierTest 6 + ChatServiceTest 新增 5 = 101 tests）

- [ ] **Step 7: 提交**

```bash
git add app/Chat/ChatService.php tests/Feature/ChatServiceTest.php tests/Feature/ChatApiTest.php
git commit -m "feat(chat): RAG 檢索注入 + 三段式回覆（High/Uncertain/Rejection by max_score）"
```
