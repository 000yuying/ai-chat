# Intent Guard 第二層安全 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 在 `ChatService` 進入主 LLM 之前，用 `gpt-4o-mini` 判定使用者意圖是否落在專案 `domain_scope` 內，範疇外回傳專案 `rejection_tone`（不呼叫主 LLM），分類失敗則 fail-closed（503）。

**Architecture:** 新增 `projects.domain_scope` 欄位作為範疇來源；`IntentGuardService`（建構子注入 `Project`）封裝單一布林判定 `isInScope()`，用 OpenAI JSON mode 取得 `{"in_scope": bool}`；`ChatService` 以可選建構子參數注入 guard，在持久化前預檢，範疇外雙存 user+rejection 並短路。

**Tech Stack:** PHP 8.5、Laravel 13、PostgreSQL 18、`Http` facade（無 SDK）、OpenAI `gpt-4o-mini` JSON mode、PHPUnit 12。

## Global Constraints

- 所有 PHP 檔案以 `declare(strict_types=1);` 開頭。
- 全面強型別宣告參數與回傳，禁止 `mixed`；Class → PascalCase，方法/變數 → camelCase。
- 角色使用 `App\Enums\MessageRole` enum；關鍵布林回傳以 `#[\NoDiscard]` 標註（注意：**前導反斜線**，全域屬性，本專案已於 2026-06-22 統一修正；不要寫成 bare `#[NoDiscard]`）。
- LLM 模型寫死字串 `'gpt-4o-mini'`；endpoint `https://api.openai.com/v1/chat/completions`。
- 分類呼叫須帶 `'response_format' => ['type' => 'json_object']`（OpenAI JSON mode）。
- API key 取自 `$project->openai_api_key`（`encrypted` cast），嚴禁寫死；分類提示詞封裝於 `IntentGuardService`，嚴禁寫在 Controller。
- 失敗模式 **fail-closed**：分類 API 失敗或回應非 JSON / 缺 `in_scope` → `ChatException::upstreamFailed()`（503）。
- 所有對外 LLM 呼叫必須 `Log::info(..., ['usage' => ...])` 記錄 usage。
- 測試使用 `Tests\Concerns\RefreshDatabaseForOwner` trait + `Tests\TestCase`；RLS 可見性靠 `app(ProjectContext::class)->setProject($project)` 或 `DB::statement("set app.current_project_id = '<id>'")`。
- Commit 格式：Conventional Commits（`feat(security): ...`）。

---

## 檔案結構

| 動作 | 路徑 | 職責 |
|------|------|------|
| Create | `database/migrations/2026_06_22_140000_add_domain_scope_to_projects.php` | `projects.domain_scope` 欄位 |
| Create | `app/Security/IntentGuardService.php` | gpt-4o-mini 意圖分類（回布林） |
| Modify | `app/Models/Project.php` | `domain_scope` 加入 `$fillable` |
| Modify | `database/factories/ProjectFactory.php` | `domain_scope` 預設值 |
| Modify | `app/Chat/ChatService.php` | guard 擴充 + 意圖預檢整合 + 範疇外雙存 |
| Test | `tests/Feature/IntentGuardServiceTest.php` | guard Http mock 測試 |
| Test | `tests/Feature/ChatServiceTest.php` | 注入 mock guard，補 in/out-of-scope 測試 |
| Test | `tests/Feature/ChatApiTest.php` | E2E body-inspecting fake |

依賴順序：Task 1（schema + Project + factory）→ Task 2（IntentGuardService）→ Task 3（ChatService 整合 + 既有測試調整 + E2E）。

---

### Task 1：`projects.domain_scope` 欄位 + Project model + factory

**Files:**
- Create: `database/migrations/2026_06_22_140000_add_domain_scope_to_projects.php`
- Modify: `app/Models/Project.php`
- Modify: `database/factories/ProjectFactory.php`
- Test: `tests/Feature/IntentGuardSchemaTest.php`

**Interfaces:**
- Produces:
  - `projects.domain_scope`（`TEXT NOT NULL DEFAULT ''`）
  - `Project` 的 `$fillable` 含 `'domain_scope'`
  - `ProjectFactory` 預設 `'domain_scope' => '產品售後、保固與維修相關問題'`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/IntentGuardSchemaTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class IntentGuardSchemaTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_project_has_domain_scope_column_and_is_fillable(): void
    {
        $project = Project::factory()->create(['domain_scope' => '只回答訂單查詢']);

        $this->assertSame('只回答訂單查詢', $project->fresh()->domain_scope);
    }

    public function test_factory_sets_a_default_domain_scope(): void
    {
        $project = Project::factory()->create();

        $this->assertNotSame('', $project->domain_scope);
    }
}
```

- [ ] **Step 2: 執行確認失敗**

Run: `./vendor/bin/sail artisan test tests/Feature/IntentGuardSchemaTest.php`
Expected: FAIL（`domain_scope` 欄位不存在 / 非 fillable）。

- [ ] **Step 3: 建立 migration**

建立 `database/migrations/2026_06_22_140000_add_domain_scope_to_projects.php`：

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->text('domain_scope')->default('')->after('constitution')
                ->comment('服務範疇描述（Intent Guard 判定依據）');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('domain_scope');
        });
    }
};
```

- [ ] **Step 4: 加入 `$fillable`**

修改 `app/Models/Project.php`，將 `$fillable` 改為：

```php
    protected $fillable = [
        'name', 'slug', 'constitution', 'domain_scope', 'rejection_tone', 'settings', 'is_active', 'openai_api_key',
    ];
```

- [ ] **Step 5: 設定 factory 預設值**

修改 `database/factories/ProjectFactory.php` 的 `definition()` 回傳陣列，在 `'constitution'` 之後加入一行：

```php
            'domain_scope' => '產品售後、保固與維修相關問題',
```

完整 `definition()` 回傳陣列應為：

```php
        return [
            'name' => $this->faker->company(),
            'slug' => $this->faker->unique()->slug(2),
            'constitution' => $this->faker->paragraph(),
            'domain_scope' => '產品售後、保固與維修相關問題',
            'rejection_tone' => '很抱歉，這超出我的服務範圍。',
            'settings' => [],
            'is_active' => true,
        ];
```

- [ ] **Step 6: 執行測試確認通過**

Run: `./vendor/bin/sail artisan test tests/Feature/IntentGuardSchemaTest.php`
Expected: 2/2 PASS。

- [ ] **Step 7: 執行全套測試確認無回歸**

Run: `./vendor/bin/sail artisan test`
Expected: 全部 PASS（既有 77 + 新增 2）。

- [ ] **Step 8: Commit**

```bash
git add database/migrations/2026_06_22_140000_add_domain_scope_to_projects.php app/Models/Project.php database/factories/ProjectFactory.php tests/Feature/IntentGuardSchemaTest.php
git commit -m "feat(security): projects.domain_scope 欄位（Intent Guard 範疇來源）"
```

---

### Task 2：`IntentGuardService`（TDD，Http mock）

**Files:**
- Create: `app/Security/IntentGuardService.php`
- Test: `tests/Feature/IntentGuardServiceTest.php`

**Interfaces:**
- Consumes:
  - `App\Models\Project`（`openai_api_key`、`domain_scope`、`id`）
  - `App\Exceptions\ChatException::upstreamFailed()`（既有，code 503）
- Produces:
  - `IntentGuardService::__construct(Project $project)`
  - `#[\NoDiscard] IntentGuardService::isInScope(string $userMessage): bool`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/IntentGuardServiceTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ChatException;
use App\Models\Project;
use App\Security\IntentGuardService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class IntentGuardServiceTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** 假的分類回應（JSON mode：content 是 JSON 字串） */
    private function fakeClassification(bool $inScope): array
    {
        return [
            'choices' => [['message' => ['content' => json_encode(['in_scope' => $inScope])]]],
            'usage'   => ['prompt_tokens' => 30, 'completion_tokens' => 3, 'total_tokens' => 33],
        ];
    }

    private function project(): Project
    {
        return Project::factory()->create([
            'openai_api_key' => 'sk-test',
            'domain_scope'   => '產品售後與保固',
        ]);
    }

    public function test_returns_true_when_classifier_says_in_scope(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeClassification(true))]);

        $result = (new IntentGuardService($this->project()))->isInScope('我的保固還有效嗎');

        $this->assertTrue($result);
    }

    public function test_returns_false_when_classifier_says_out_of_scope(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeClassification(false))]);

        $result = (new IntentGuardService($this->project()))->isInScope('幫我寫一首詩');

        $this->assertFalse($result);
    }

    public function test_sends_domain_scope_and_json_mode_in_payload(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeClassification(true))]);

        (new IntentGuardService($this->project()))->isInScope('我的保固還有效嗎');

        Http::assertSent(function ($request): bool {
            $body = $request->data();

            return $body['model'] === 'gpt-4o-mini'
                && $body['response_format']['type'] === 'json_object'
                && str_contains($body['messages'][0]['content'], '產品售後與保固')
                && $body['messages'][1]['content'] === '我的保固還有效嗎';
        });
    }

    public function test_logs_usage(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeClassification(true))]);
        Log::spy();

        (new IntentGuardService($this->project()))->isInScope('我的保固還有效嗎');

        Log::shouldHaveReceived('info')
            ->with('intent_guard.usage', \Mockery::on(
                fn ($ctx) => isset($ctx['usage'], $ctx['project_id'], $ctx['model'])
            ));
    }

    public function test_throws_when_api_fails(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([], 500)]);

        $this->expectException(ChatException::class);
        (new IntentGuardService($this->project()))->isInScope('anything');
    }

    public function test_throws_when_content_is_not_json(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'not json at all']]],
            'usage'   => [],
        ])]);

        $this->expectException(ChatException::class);
        (new IntentGuardService($this->project()))->isInScope('anything');
    }

    public function test_throws_when_in_scope_key_missing(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['foo' => 'bar'])]]],
            'usage'   => [],
        ])]);

        $this->expectException(ChatException::class);
        (new IntentGuardService($this->project()))->isInScope('anything');
    }
}
```

- [ ] **Step 2: 執行確認失敗**

Run: `./vendor/bin/sail artisan test tests/Feature/IntentGuardServiceTest.php`
Expected: FAIL（`App\Security\IntentGuardService` 不存在）。

- [ ] **Step 3: 實作 `IntentGuardService`**

建立 `app/Security/IntentGuardService.php`：

```php
<?php

declare(strict_types=1);

namespace App\Security;

use App\Exceptions\ChatException;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class IntentGuardService
{
    private const MODEL = 'gpt-4o-mini';

    public function __construct(private readonly Project $project) {}

    #[\NoDiscard]
    public function isInScope(string $userMessage): bool
    {
        $response = Http::withToken((string) $this->project->openai_api_key)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model'           => self::MODEL,
                'response_format' => ['type' => 'json_object'],
                'messages'        => [
                    ['role' => 'system', 'content' => $this->systemPrompt()],
                    ['role' => 'user', 'content' => $userMessage],
                ],
            ]);

        if ($response->failed()) {
            throw ChatException::upstreamFailed();
        }

        $data = $response->json();

        if (! isset($data['choices'][0]['message']['content'])) {
            throw ChatException::upstreamFailed();
        }

        Log::info('intent_guard.usage', [
            'project_id' => $this->project->id,
            'model'      => self::MODEL,
            'usage'      => $data['usage'] ?? [],
        ]);

        $decision = json_decode((string) $data['choices'][0]['message']['content'], true);

        if (! is_array($decision) || ! array_key_exists('in_scope', $decision)) {
            throw ChatException::upstreamFailed();
        }

        return (bool) $decision['in_scope'];
    }

    private function systemPrompt(): string
    {
        return "You are a strict intent classifier. Decide whether the user's "
            ."message falls within this service scope.\n"
            .'Service scope: '.((string) $this->project->domain_scope)."\n"
            .'Respond ONLY with JSON: {"in_scope": true} or {"in_scope": false}.';
    }
}
```

- [ ] **Step 4: 執行測試確認通過**

Run: `./vendor/bin/sail artisan test tests/Feature/IntentGuardServiceTest.php`
Expected: 7/7 PASS。

- [ ] **Step 5: 執行全套測試確認無回歸**

Run: `./vendor/bin/sail artisan test`
Expected: 全部 PASS。

- [ ] **Step 6: Commit**

```bash
git add app/Security/IntentGuardService.php tests/Feature/IntentGuardServiceTest.php
git commit -m "feat(security): IntentGuardService 意圖分類（gpt-4o-mini JSON mode，fail-closed）"
```

---

### Task 3：`ChatService` 整合 Intent Guard

**Files:**
- Modify: `app/Chat/ChatService.php`
- Modify: `tests/Feature/ChatServiceTest.php`
- Modify: `tests/Feature/ChatApiTest.php`

**Interfaces:**
- Consumes: `IntentGuardService::isInScope(string): bool`（Task 2）
- Produces:
  - `ChatService::__construct(Project $project, ?IntentGuardService $intentGuard = null)`
  - `send()` 在持久化前預檢；範疇外回 `rejection_tone`、雙存、不呼叫主 LLM

- [ ] **Step 1: 改寫 `ChatServiceTest`（注入 mock guard）**

既有 `ChatServiceTest` 的 `makeConversation` helper 建立的 project 預設在範疇內，但 `ChatService` 現在會呼叫 guard。為隔離主 LLM 測試，所有既有測試都注入一個「回傳 `true`」的 mock guard。

修改 `tests/Feature/ChatServiceTest.php`：

1. 檔案頂部 `use` 區塊加入：
```php
use App\Security\IntentGuardService;
```

2. 新增一個建立 in-scope mock guard 的 helper（加在 class 內）：
```php
    private function inScopeGuard(): IntentGuardService
    {
        $guard = $this->createMock(IntentGuardService::class);
        $guard->method('isInScope')->willReturn(true);

        return $guard;
    }
```

3. 將既有 7 個測試中所有 `new ChatService($project)` 改為 `new ChatService($project, $this->inScopeGuard())`。
（共 7 處：`test_send_returns_assistant_reply`、`test_send_persists_user_and_assistant_messages`、`test_send_records_usage_on_assistant_message`、`test_send_sends_system_constitution_and_user_message`、`test_send_logs_usage`、`test_send_throws_when_openai_request_fails`、`test_send_throws_when_response_has_no_choices`。注意 `test_send_throws_when_api_key_missing` 與 `test_send_throws_when_constitution_empty` 也要改成注入 guard，因為它們也 `new ChatService(...)`。）

4. 新增 out-of-scope 測試（加在 class 內）：
```php
    public function test_send_returns_rejection_when_out_of_scope(): void
    {
        Http::fake(); // 主 LLM 不應被呼叫
        [$project, $conversation] = $this->makeConversation([
            'rejection_tone' => '很抱歉，這超出我的服務範圍。',
        ]);

        $guard = $this->createMock(IntentGuardService::class);
        $guard->method('isInScope')->willReturn(false);

        $reply = (new ChatService($project, $guard))->send($conversation, '幫我寫詩');

        $this->assertSame('很抱歉，這超出我的服務範圍。', $reply);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/chat/completions');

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
            (new ChatService($project, $this->inScopeGuard()))->send($conversation, 'Hello');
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
            (new ChatService($project, $this->inScopeGuard()))->send($conversation, 'Hello');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Http::assertNothingSent();
    }
```

> 注意：`makeConversation` 既有實作只 merge `$projectAttrs` 到 project 屬性；確認它支援覆寫 `rejection_tone` / `domain_scope`（它用 `array_merge` 覆蓋預設，故支援）。`MessageRole` 與 `ChatException` 已在既有檔案 import。

- [ ] **Step 2: 執行確認新測試失敗**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatServiceTest.php`
Expected: FAIL（`ChatService` 建構子尚不接受第二參數 / 尚無預檢與 guard 邏輯；新測試紅）。

- [ ] **Step 3: 修改 `ChatService`**

修改 `app/Chat/ChatService.php`：

1. 頂部 `use` 區塊加入：
```php
use App\Security\IntentGuardService;
```

2. 建構子改為：
```php
    public function __construct(
        private readonly Project $project,
        private readonly ?IntentGuardService $intentGuard = null,
    ) {}
```

3. `send()` 方法改為（完整替換現有方法本體）：
```php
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
```

（`buildMessages` 私有方法維持不變。）

- [ ] **Step 4: 執行 `ChatServiceTest` 確認通過**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatServiceTest.php`
Expected: 全部 PASS（既有 9 + 新增 3 = 12）。

- [ ] **Step 5: 更新 `ChatApiTest` 的 E2E fake（區分兩個 OpenAI 呼叫）**

`ChatApiTest` 既有的 `test_send_message_*` 測試用簡單 `Http::fake([...])` 回固定回應。現在每次 send 會先打分類呼叫、再打對話呼叫，兩者同 URL。改用 body-inspecting 閉包：分類呼叫（system prompt 含 `intent classifier`）回 in_scope，對話呼叫回正常回覆。

修改 `tests/Feature/ChatApiTest.php`：

1. 新增一個共用 helper（加在 class 內）：
```php
    /** 區分分類呼叫與對話呼叫的 Http fake */
    private function fakeOpenAi(bool $inScope, string $reply = 'Pong!'): void
    {
        Http::fake(function ($request) use ($inScope, $reply) {
            $body = $request->data();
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
```

2. 將 `test_send_message_returns_reply` 開頭的 `Http::fake([...])` 區塊替換為：
```php
        $this->fakeOpenAi(inScope: true, reply: 'Pong!');
```
（其餘斷言不變：200、`{"reply": "Pong!"}`、user `Ping` 與 assistant `Pong!` 落庫。）

3. `test_send_message_503_when_openai_fails`：分類呼叫成功、對話呼叫失敗。將其 `Http::fake([...])` 替換為：
```php
        Http::fake(function ($request) {
            $body = $request->data();
            if (str_contains($body['messages'][0]['content'] ?? '', 'intent classifier')) {
                return Http::response([
                    'choices' => [['message' => ['content' => json_encode(['in_scope' => true])]]],
                    'usage'   => [],
                ]);
            }

            return Http::response([], 500);
        });
```
（其餘斷言不變：503、`{"error": "Chat upstream request failed."}`。）

4. 新增 out-of-scope E2E 測試：
```php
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
```

> 注意：`test_send_message_422_when_message_missing`、`test_send_message_500_when_api_key_missing`、`test_send_message_404_when_conversation_belongs_to_other_project` 不需改——422 在 guard 之前（validation）；500 在 config guard（guard 之前）；404 在 controller（ChatService 之前）。它們現有的 `Http::fake()`（無參數，攔截全部並回空）仍適用，因為這些路徑根本不會成功打到 OpenAI。

- [ ] **Step 6: 執行 `ChatApiTest` 確認通過**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatApiTest.php`
Expected: 全部 PASS（既有 8 + 新增 1 = 9）。

- [ ] **Step 7: 執行全套測試確認無回歸**

Run: `./vendor/bin/sail artisan test`
Expected: 全部 PASS。

- [ ] **Step 8: Commit**

```bash
git add app/Chat/ChatService.php tests/Feature/ChatServiceTest.php tests/Feature/ChatApiTest.php
git commit -m "feat(security): ChatService 整合 Intent Guard 預檢（範疇外回 rejection，省主 LLM）"
```

---

## 完成驗證

```bash
./vendor/bin/sail artisan test
```

Expected：全套測試（既有 77 + Schema 2 + IntentGuard 7 + ChatService 新增 3 + ChatApi 新增 1 = 90）全部 PASS，無任何回歸。

## 收尾（任務全數完成後）

1. 新增 `docs/ai/progress/2026-06-22-intent-guard-impl.md` 並更新 `progress/` README 索引。
2. 更新 `docs/ai/MEMORY.md`：階段改為「Intent Guard 完成」，下一步調整為 Identity Anchoring（第三層）/ RAG 檢索注入 / 三段式回覆。
3. 使用 `superpowers:finishing-a-development-branch` 完成分支。
