# Chat API Core Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 建立 Chat API 對話主鏈路——建立對話、發送訊息、呼叫 OpenAI `gpt-4o-mini` 取得回覆，並將 token usage 記錄至 assistant `Message.usage` 與 Log。

**Architecture:** URL path 帶 `{project}`，`SetProjectContext` middleware 解析專案、驗證啟用、設定租戶 GUC；`ChatController` 兩端點（建立對話 / 發送訊息）薄薄轉發；`ChatService`（建構子注入 `Project`）封裝 OpenAI HTTP 呼叫、訊息持久化、usage 記錄；`ChatException` 攜帶 HTTP 狀態碼經 `bootstrap/app.php` render 成 JSON。

**Tech Stack:** PHP 8.5、Laravel 13、PostgreSQL 18（RLS）、`Http` facade（無 SDK）、PHPUnit 12。

## Global Constraints

- 所有 PHP 檔案以 `declare(strict_types=1);` 開頭。
- 全面強型別宣告參數與回傳，禁止 `mixed`；Class → PascalCase，方法/變數 → camelCase。
- 角色使用 `App\Enums\MessageRole` enum（`User` / `Assistant` / `System`），禁止魔術字串。
- 關鍵回傳以 `#[NoDiscard]` 標註（`ChatService::send`）。
- LLM 模型寫死字串 `'gpt-4o-mini'`；endpoint `https://api.openai.com/v1/chat/completions`。
- API key 取自 `$project->openai_api_key`（`encrypted` cast），**嚴禁**寫死。
- system prompt 取自 `$project->constitution`，封裝於 `ChatService`，**嚴禁**寫在 Controller。
- 所有對外 LLM 呼叫必須 `Log::info('chat.usage', ...)` 記錄 usage。
- Conversation/Message 透過 `BelongsToProject` 自動填入 `project_id`（context 已設定時），並受 RLS 全域 scope 限縮。
- 測試使用 `Tests\Concerns\RefreshDatabaseForOwner` trait + `Tests\TestCase`；RLS 可見性靠 `DB::statement("set app.current_project_id = '<id>'")` 設定 GUC（沿用 `EmbeddingServiceTest` 慣例）。
- Commit 格式：Conventional Commits（`feat(chat): ...`）。

---

## 檔案結構

| 動作 | 路徑 | 職責 |
|------|------|------|
| Create | `app/Exceptions/ChatException.php` | Chat 錯誤（攜帶 HTTP 狀態碼） |
| Create | `app/Chat/ChatService.php` | LLM 呼叫 + 訊息持久化 + usage 記錄 |
| Create | `app/Http/Middleware/SetProjectContext.php` | 解析 project + 驗證啟用 + 設定租戶 context |
| Create | `app/Http/Controllers/ChatController.php` | 兩端點：建立對話、發送訊息 |
| Create | `routes/api.php` | Chat 路由群組 |
| Modify | `bootstrap/app.php` | 註冊 api 路由檔、`project.context` 別名、`ChatException` render |
| Test | `tests/Unit/ChatExceptionTest.php` | named constructor 訊息 + 狀態碼 |
| Test | `tests/Feature/ChatServiceTest.php` | Http mock 核心流程 |
| Test | `tests/Feature/ChatApiTest.php` | 端點整合（建立對話 + 發送訊息 + 錯誤碼） |

依賴順序：Task 1（ChatException）→ Task 2（ChatService）→ Task 3（路由 + middleware + createConversation）→ Task 4（sendMessage）。

---

### Task 1：`ChatException`（攜帶 HTTP 狀態碼）+ render 註冊

**Files:**
- Create: `app/Exceptions/ChatException.php`
- Modify: `bootstrap/app.php`
- Test: `tests/Unit/ChatExceptionTest.php`

**Interfaces:**
- Produces:
  - `ChatException::notConfigured(): self` — message `'Chat is not configured for this project.'`，code `500`
  - `ChatException::upstreamFailed(): self` — message `'Chat upstream request failed.'`，code `503`
  - `bootstrap/app.php` 將 `ChatException` render 成 `{"error": "<message>"}` + 對應狀態碼

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Unit/ChatExceptionTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ChatException;
use Tests\TestCase;

class ChatExceptionTest extends TestCase
{
    public function test_not_configured_has_message_and_500_code(): void
    {
        $e = ChatException::notConfigured();

        $this->assertInstanceOf(ChatException::class, $e);
        $this->assertSame('Chat is not configured for this project.', $e->getMessage());
        $this->assertSame(500, $e->getCode());
    }

    public function test_upstream_failed_has_message_and_503_code(): void
    {
        $e = ChatException::upstreamFailed();

        $this->assertSame('Chat upstream request failed.', $e->getMessage());
        $this->assertSame(503, $e->getCode());
    }
}
```

- [ ] **Step 2: 執行確認失敗**

Run: `./vendor/bin/sail artisan test tests/Unit/ChatExceptionTest.php`
Expected: FAIL（`App\Exceptions\ChatException` 不存在）。

- [ ] **Step 3: 實作 `ChatException`**

建立 `app/Exceptions/ChatException.php`：

```php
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
```

- [ ] **Step 4: 執行測試確認通過**

Run: `./vendor/bin/sail artisan test tests/Unit/ChatExceptionTest.php`
Expected: 2/2 PASS。

- [ ] **Step 5: 在 `bootstrap/app.php` 註冊 render**

修改 `bootstrap/app.php`：頂部 `use` 區塊加入兩行 import，並在 `withExceptions` callback 內加入 render。

頂部 import（與既有 `use` 並列）：

```php
use App\Exceptions\ChatException;
use Illuminate\Http\JsonResponse;
```

`withExceptions` callback 改為（保留既有 `shouldRenderJsonWhen`）：

```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->render(function (ChatException $e): JsonResponse {
        $status = $e->getCode() !== 0 ? (int) $e->getCode() : 500;

        return response()->json(['error' => $e->getMessage()], $status);
    });

    $exceptions->shouldRenderJsonWhen(
        fn (Request $request) => $request->is('api/*'),
    );
})->create();
```

> 注意：`getCode()` 在無 code 時回傳 `0`，故以三元運算回退 500。`Request` 已於檔案頂部 import。

- [ ] **Step 6: 執行全套測試確認無回歸**

Run: `./vendor/bin/sail artisan test`
Expected: 全部 PASS（含既有 58 測試 + 新增 2）。

- [ ] **Step 7: Commit**

```bash
git add app/Exceptions/ChatException.php bootstrap/app.php tests/Unit/ChatExceptionTest.php
git commit -m "feat(chat): ChatException 攜帶 HTTP 狀態碼 + render 註冊"
```

---

### Task 2：`ChatService`（TDD，Http mock）

**Files:**
- Create: `app/Chat/ChatService.php`
- Test: `tests/Feature/ChatServiceTest.php`

**Interfaces:**
- Consumes:
  - `ChatException::notConfigured()`、`ChatException::upstreamFailed()`（Task 1）
  - `App\Models\Project`（`openai_api_key`、`constitution`、`id`）
  - `App\Models\Conversation`（`messages()` relation）
  - `App\Models\Message`、`App\Enums\MessageRole`
- Produces:
  - `ChatService::__construct(Project $project)`
  - `#[NoDiscard] ChatService::send(Conversation $conversation, string $userMessage): string` — 回傳 assistant 回覆文字

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/ChatServiceTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Chat\ChatService;
use App\Enums\MessageRole;
use App\Exceptions\ChatException;
use App\Models\Conversation;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ChatServiceTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** 假的 OpenAI chat completions 回應 */
    private function fakeChatResponse(string $content = 'Hello there!'): array
    {
        return [
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
            'usage'   => ['prompt_tokens' => 12, 'completion_tokens' => 8, 'total_tokens' => 20],
        ];
    }

    /** 建立 project + conversation，並設定 RLS GUC 使後續查詢可見 */
    private function makeConversation(array $projectAttrs = []): array
    {
        $project = Project::factory()->create(array_merge([
            'openai_api_key' => 'sk-test',
            'constitution'   => 'You are a helpful assistant.',
        ], $projectAttrs));

        DB::statement("set app.current_project_id = '{$project->id}'");
        $conversation = Conversation::factory()->create(['project_id' => $project->id]);

        return [$project, $conversation];
    }

    public function test_send_returns_assistant_reply(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse('Hi, how can I help?'))]);
        [$project, $conversation] = $this->makeConversation();

        $reply = (new ChatService($project))->send($conversation, 'Hello');

        $this->assertSame('Hi, how can I help?', $reply);
    }

    public function test_send_persists_user_and_assistant_messages(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        (new ChatService($project))->send($conversation, 'Hello');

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

        (new ChatService($project))->send($conversation, 'Hello');

        $assistant = $conversation->messages()->where('role', MessageRole::Assistant->value)->first();
        $this->assertSame(20, $assistant->usage['total_tokens']);
    }

    public function test_send_sends_system_constitution_and_user_message(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        (new ChatService($project))->send($conversation, 'Hello');

        Http::assertSent(function ($request): bool {
            $body = $request->data();

            return $body['model'] === 'gpt-4o-mini'
                && $body['messages'][0]['role'] === 'system'
                && $body['messages'][0]['content'] === 'You are a helpful assistant.'
                && $body['messages'][1]['role'] === 'user'
                && $body['messages'][1]['content'] === 'Hello';
        });
    }

    public function test_send_logs_usage(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        Log::spy();
        [$project, $conversation] = $this->makeConversation();

        (new ChatService($project))->send($conversation, 'Hello');

        Log::shouldHaveReceived('info')
            ->with('chat.usage', \Mockery::on(
                fn ($ctx) => isset($ctx['usage'], $ctx['project_id'], $ctx['model'])
            ));
    }

    public function test_send_throws_when_api_key_missing(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation(['openai_api_key' => null]);

        $this->expectException(ChatException::class);
        (new ChatService($project))->send($conversation, 'Hello');
    }

    public function test_send_throws_when_openai_request_fails(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([], 500)]);
        [$project, $conversation] = $this->makeConversation();

        $this->expectException(ChatException::class);
        (new ChatService($project))->send($conversation, 'Hello');
    }

    public function test_send_throws_when_response_has_no_choices(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response(['usage' => []], 200)]);
        [$project, $conversation] = $this->makeConversation();

        $this->expectException(ChatException::class);
        (new ChatService($project))->send($conversation, 'Hello');
    }
}
```

- [ ] **Step 2: 執行確認失敗**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatServiceTest.php`
Expected: FAIL（`App\Chat\ChatService` 不存在）。

- [ ] **Step 3: 實作 `ChatService`**

建立 `app/Chat/ChatService.php`：

```php
<?php

declare(strict_types=1);

namespace App\Chat;

use App\Enums\MessageRole;
use App\Exceptions\ChatException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatService
{
    private const MODEL = 'gpt-4o-mini';

    public function __construct(private readonly Project $project) {}

    #[NoDiscard]
    public function send(Conversation $conversation, string $userMessage): string
    {
        if ($this->project->openai_api_key === null) {
            throw ChatException::notConfigured();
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
```

> `#[NoDiscard]` 沿用 `EmbeddingService::embedQuery` 的標註寫法（與 codebase 既有慣例一致，不加前導反斜線、不另行 import）。

- [ ] **Step 4: 執行測試確認通過**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatServiceTest.php`
Expected: 8/8 PASS。

- [ ] **Step 5: 執行全套測試確認無回歸**

Run: `./vendor/bin/sail artisan test`
Expected: 全部 PASS。

- [ ] **Step 6: Commit**

```bash
git add app/Chat/ChatService.php tests/Feature/ChatServiceTest.php
git commit -m "feat(chat): ChatService 呼叫 gpt-4o-mini + 訊息持久化 + usage 記錄"
```

---

### Task 3：路由 + `SetProjectContext` middleware + `ChatController::createConversation`

**Files:**
- Create: `app/Http/Middleware/SetProjectContext.php`
- Create: `app/Http/Controllers/ChatController.php`
- Create: `routes/api.php`
- Modify: `bootstrap/app.php`
- Test: `tests/Feature/ChatApiTest.php`

**Interfaces:**
- Consumes: `App\Tenancy\ProjectContext::setProject(Project|string)`、`App\Models\Project`（`is_active`）
- Produces:
  - middleware 別名 `project.context` → `SetProjectContext`
  - `POST /api/projects/{project}/conversations` → `ChatController::createConversation(Project $project): JsonResponse`，回傳 `201` + `{"conversation_id": "<uuid>"}`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/ChatApiTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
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
}
```

> `assertDatabaseHas` 使用預設 `pgsql` 連線；請求結束後該連線的 `app.current_project_id` GUC 仍為本專案，RLS 允許查得該列。

- [ ] **Step 2: 執行確認失敗**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatApiTest.php`
Expected: FAIL（路由 `/api/projects/...` 不存在，回 404 但結構不符 / 或路由檔未註冊）。

- [ ] **Step 3: 實作 `SetProjectContext` middleware**

建立 `app/Http/Middleware/SetProjectContext.php`：

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Project;
use App\Tenancy\ProjectContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetProjectContext
{
    public function __construct(private readonly ProjectContext $projectContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');

        if (! $project instanceof Project) {
            $project = Project::findOrFail($project);
        }

        if (! $project->is_active) {
            return response()->json(['error' => 'Project is not active.'], 403);
        }

        $this->projectContext->setProject($project);

        return $next($request);
    }
}
```

- [ ] **Step 4: 實作 `ChatController`（僅 createConversation）**

建立 `app/Http/Controllers/ChatController.php`：

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

class ChatController extends Controller
{
    public function createConversation(Project $project): JsonResponse
    {
        $conversation = Conversation::create(['external_user_id' => null]);

        return response()->json(['conversation_id' => $conversation->id], 201);
    }
}
```

> `project_id` 由 `BelongsToProject` 的 `creating` hook 自 context 自動填入，無需顯式帶入。`$project` 參數使路由模型綁定生效（觸發 404）並語意明確。

- [ ] **Step 5: 建立 `routes/api.php`**

建立 `routes/api.php`：

```php
<?php

declare(strict_types=1);

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::prefix('projects/{project}')
    ->middleware('project.context')
    ->group(function (): void {
        Route::post('conversations', [ChatController::class, 'createConversation']);
    });
```

- [ ] **Step 6: 在 `bootstrap/app.php` 註冊 api 路由檔與 middleware 別名**

修改 `bootstrap/app.php`：

`withRouting` 加入 `api:` 參數：

```php
->withRouting(
    web: __DIR__.'/../routes/web.php',
    api: __DIR__.'/../routes/api.php',
    commands: __DIR__.'/../routes/console.php',
    health: '/up',
)
```

`withMiddleware` callback 加入別名（保留既有 `api(append: [...])`）：

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->api(append: [
        \App\Http\Middleware\GlobalRedlineMiddleware::class,
    ]);

    $middleware->alias([
        'project.context' => \App\Http\Middleware\SetProjectContext::class,
    ]);
})
```

- [ ] **Step 7: 執行測試確認通過**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatApiTest.php`
Expected: 3/3 PASS。

- [ ] **Step 8: 執行全套測試確認無回歸**

Run: `./vendor/bin/sail artisan test`
Expected: 全部 PASS。

- [ ] **Step 9: Commit**

```bash
git add app/Http/Middleware/SetProjectContext.php app/Http/Controllers/ChatController.php routes/api.php bootstrap/app.php tests/Feature/ChatApiTest.php
git commit -m "feat(chat): 路由 + SetProjectContext middleware + 建立對話端點"
```

---

### Task 4：`ChatController::sendMessage` 端點

**Files:**
- Modify: `app/Http/Controllers/ChatController.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/ChatApiTest.php`（新增方法）

**Interfaces:**
- Consumes: `ChatService::send(Conversation, string): string`（Task 2）、`App\Models\Conversation`
- Produces:
  - `POST /api/projects/{project}/conversations/{conversation}/messages` → `ChatController::sendMessage(Project $project, Conversation $conversation, Request $request): JsonResponse`，回傳 `{"reply": "<content>"}`

- [ ] **Step 1: 在 `tests/Feature/ChatApiTest.php` 新增測試方法**

於 `ChatApiTest` class 內新增以下方法（檔案頂部 `use` 區塊補上 `use App\Models\Conversation;`、`use Illuminate\Support\Facades\DB;`、`use Illuminate\Support\Facades\Http;`）：

```php
    public function test_send_message_returns_reply(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'Pong!']]],
            'usage'   => ['prompt_tokens' => 5, 'completion_tokens' => 2, 'total_tokens' => 7],
        ])]);

        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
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

        // 在 project B 底下建立對話
        DB::statement("set app.current_project_id = '{$projectB->id}'");
        $convB = Conversation::factory()->create(['project_id' => $projectB->id]);

        // 以 project A 的路徑存取 project B 的對話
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
        Http::fake(['https://api.openai.com/*' => Http::response([], 500)]);
        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(503)->assertJson(['error' => 'Chat upstream request failed.']);
    }
```

- [ ] **Step 2: 執行確認失敗**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatApiTest.php`
Expected: FAIL（messages 路由不存在 / `sendMessage` 方法不存在）。

- [ ] **Step 3: 在 `routes/api.php` 新增 messages 路由**

修改 `routes/api.php` 的 group callback，加入第二條路由：

```php
Route::prefix('projects/{project}')
    ->middleware('project.context')
    ->group(function (): void {
        Route::post('conversations', [ChatController::class, 'createConversation']);
        Route::post('conversations/{conversation}/messages', [ChatController::class, 'sendMessage']);
    });
```

- [ ] **Step 4: 在 `ChatController` 新增 `sendMessage`**

修改 `app/Http/Controllers/ChatController.php`：頂部 `use` 加入 `use App\Chat\ChatService;`、`use App\Models\Conversation;`、`use Illuminate\Http\Request;`，並新增方法：

```php
    public function sendMessage(Project $project, Conversation $conversation, Request $request): JsonResponse
    {
        if ($conversation->project_id !== $project->id) {
            abort(404);
        }

        $validated = $request->validate([
            'message' => ['required', 'string'],
        ]);

        $reply = (new ChatService($project))->send($conversation, $validated['message']);

        return response()->json(['reply' => $reply]);
    }
```

> conversation/project 比對為顯式權限防線；即使 RLS 全域 scope 已過濾（GUC=A 時 B 的對話查無 → 隱式綁定 404），此檢查確保任何情況下都不洩漏跨租戶資料。

- [ ] **Step 5: 執行測試確認通過**

Run: `./vendor/bin/sail artisan test tests/Feature/ChatApiTest.php`
Expected: 全部 PASS（3 個既有 + 5 個新增 = 8）。

- [ ] **Step 6: 執行全套測試確認無回歸**

Run: `./vendor/bin/sail artisan test`
Expected: 全部 PASS。

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/ChatController.php routes/api.php tests/Feature/ChatApiTest.php
git commit -m "feat(chat): 發送訊息端點（多輪對話 + 跨租戶防護 + 錯誤碼）"
```

---

## 完成驗證

```bash
./vendor/bin/sail artisan test
```

Expected：全套測試（既有 58 + ChatException 2 + ChatService 8 + ChatApi 8 = 76）全部 PASS，無任何回歸。

## 收尾（任務全數完成後）

1. 新增 `docs/ai/progress/2026-06-22-chat-api-core-impl.md` 並更新 `progress/` README 索引。
2. 更新 `docs/ai/MEMORY.md`：階段改為「Chat API Core 完成」，下一步調整為 Intent Guard（第二層）/ 三段式回覆。
3. 使用 `superpowers:finishing-a-development-branch` 完成分支。
