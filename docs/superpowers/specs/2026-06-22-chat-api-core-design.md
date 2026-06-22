# Chat API Core 設計

**日期：** 2026-06-22
**狀態：** 已確認，待實作

## 背景

完成 RAG embedding 與 Global Redline 安全層後，進入對話主鏈路。本切片建立「Chat API Core」——通用的對話進入點：建立對話、發送訊息、呼叫 LLM 取得回覆，並記錄 token usage。

本切片**不含** Intent Guard（第二層安全，ADR 0003）與三段式回覆（ADR 0004），留待後續切片。

## 決策摘要

| 項目 | 決定 |
|------|------|
| LLM Provider | OpenAI `gpt-4o-mini`（HTTP，沿用 `Http` facade，無 SDK） |
| 專案識別 | URL path 參數 `/api/projects/{project}/...`（安全性優於 header/body） |
| 對話模型 | 兩端點：建立對話 + 發送訊息；發送訊息必帶 `conversation_id`（path 參數） |
| 多輪對話 | 每次發送讀取該 conversation 完整歷史，連同 system prompt 一起送 LLM |
| Token 記錄 | 寫入 assistant `Message.usage`（既有欄位）+ `Log::info('chat.usage', ...)` |
| Prompt 來源 | system prompt 取自 `Project.constitution`，封裝於 `ChatService`（禁止寫在 Controller） |

## 架構概覽

```
POST /api/projects/{project}/conversations
    │ [project.context middleware] 驗證 is_active → ProjectContext::setProject()
    ▼
ChatController::createConversation(Project $project)
    └── Conversation::create() → {"conversation_id": "<uuid>"}

POST /api/projects/{project}/conversations/{conversation}/messages
    │ [GlobalRedlineMiddleware] message 紅線比對 → 403
    │ [project.context middleware] 驗證 is_active → ProjectContext::setProject()
    ▼
ChatController::sendMessage(Project $project, Conversation $conversation, Request)
    ├── 驗證 conversation.project_id === project.id（否則 404）
    └── (new ChatService($project))->send($conversation, $message)
            ├── 存 user message
            ├── 組 messages 陣列（system constitution + 歷史）
            ├── Http → OpenAI gpt-4o-mini
            ├── 存 assistant message（含 usage）
            ├── Log::info('chat.usage', ...)
            └── return reply 字串
    └── {"reply": "<assistant content>"}
```

## 元件說明

### 路由註冊

`routes/api.php`（**新建**）：

```php
Route::prefix('projects/{project}')
    ->middleware('project.context')
    ->group(function (): void {
        Route::post('conversations', [ChatController::class, 'createConversation']);
        Route::post('conversations/{conversation}/messages', [ChatController::class, 'sendMessage']);
    });
```

`bootstrap/app.php` 需在 `withRouting()` 加入 `api: __DIR__.'/../routes/api.php'`（目前未註冊 api 路由檔），並以別名 `project.context` 註冊 `SetProjectContext` middleware。

### `SetProjectContext` Middleware

```php
namespace App\Http\Middleware;

class SetProjectContext
{
    public function __construct(private readonly ProjectContext $projectContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');
        if (! $project instanceof Project) {
            $project = Project::findOrFail($project); // 不存在 → 404
        }

        if (! $project->is_active) {
            return response()->json(['error' => 'Project is not active.'], 403);
        }

        $this->projectContext->setProject($project);

        return $next($request);
    }
}
```

- 對 `$request->route('project')` 做型別防禦：依 middleware 與 `SubstituteBindings` 的執行順序，該值可能是原始字串或已綁定的 `Project`，兩者皆正確處理。
- `setProject()` 設定 `app.current_project_id` GUC，使 `BelongsToProject` 全域 scope 生效——後續 `{conversation}` 綁定與 `ChatService` 的歷史查詢都自動限縮在此 project。

### `ChatController`

```php
namespace App\Http\Controllers;

class ChatController extends Controller
{
    public function createConversation(Project $project): JsonResponse
    {
        $conversation = Conversation::create(['external_user_id' => null]);

        return response()->json(['conversation_id' => $conversation->id], 201);
    }

    public function sendMessage(Project $project, Conversation $conversation, Request $request): JsonResponse
    {
        if ($conversation->project_id !== $project->id) {
            abort(404);
        }

        $validated = $request->validate(['message' => ['required', 'string']]);

        $reply = (new ChatService($project))->send($conversation, $validated['message']);

        return response()->json(['reply' => $reply]);
    }
}
```

- `project_id` 由 `BelongsToProject` 的 `creating` hook 自動填入（context 已設定），故 `Conversation::create()` 不需顯式帶 `project_id`。
- conversation/project 比對為**顯式權限檢查**（即使全域 scope 已過濾，仍保留此防線，符合「禁止無權限檢查」原則）。

### `ChatService`

```php
namespace App\Chat;

class ChatService
{
    public function __construct(private readonly Project $project) {}

    #[NoDiscard]
    public function send(Conversation $conversation, string $userMessage): string {}
}
```

**`send()` 邏輯：**
1. 存 user message：`$conversation->messages()->create(['role' => MessageRole::User, 'content' => $userMessage])`。
2. 讀歷史：`$conversation->messages()->orderBy('created_at')->get()`（含剛存的 user message）。
3. 組 OpenAI messages 陣列：開頭一則 `['role' => 'system', 'content' => $this->project->constitution]`，其後將每則 message map 成 `['role' => $m->role->value, 'content' => $m->content]`。
4. `Http::withToken($this->project->openai_api_key)->post('https://api.openai.com/v1/chat/completions', ['model' => 'gpt-4o-mini', 'messages' => [...]])`。
5. 失敗（`$response->failed()`）→ 拋 `ChatException::upstreamFailed()`。
6. payload 防禦：`$data['choices'][0]['message']['content']` 不存在 → 拋 `ChatException::upstreamFailed()`。
7. 存 assistant message：`['role' => MessageRole::Assistant, 'content' => $reply, 'usage' => $data['usage'] ?? null]`。
8. `Log::info('chat.usage', ['project_id' => $this->project->id, 'model' => 'gpt-4o-mini', 'usage' => $data['usage'] ?? []])`。
9. 回傳 `$reply`。

- API key 為 null → 拋 `ChatException::notConfigured()`（在組 messages 前先檢查）。
- 比照 `EmbeddingService`：建構子注入 `Project`、`Http::withToken`、model 寫死字串、`Log::info` 記 usage。

### `ChatException`

```php
namespace App\Exceptions;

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

`bootstrap/app.php` 的 `withExceptions` 註冊 render：

```php
$exceptions->render(function (ChatException $e, Request $request) {
    return response()->json(['error' => $e->getMessage()], $e->getCode() ?: 500);
});
```

## 錯誤處理

| 情境 | 處理 | 狀態碼 |
|------|------|--------|
| `message` 命中 Global Redline | `GlobalRedlineMiddleware` 攔截 | 403 |
| project 不存在 | `findOrFail` | 404 |
| project `is_active = false` | `SetProjectContext` | 403 |
| conversation 不存在／不屬於此 project | 隱式綁定 + 顯式比對 | 404 |
| `message` 缺失或非字串 | `validate` | 422 |
| `openai_api_key` 為 null | `ChatException::notConfigured()` | 500 |
| OpenAI 請求失敗／回應格式異常 | `ChatException::upstreamFailed()` | 503 |

## 資料寫入

- **Conversation**：`project_id`（自動）、`external_user_id`（null）、`context_summary`（null）。
- **Message**（user）：`role=user`、`content`、`project_id`（自動）。
- **Message**（assistant）：`role=assistant`、`content`、`usage`（OpenAI usage 物件）、`project_id`（自動）。
- 不新增資料表——token usage 複用既有 `Message.usage` array 欄位。

## 新增/修改檔案

| 動作 | 檔案 | 職責 |
|------|------|------|
| Create | `routes/api.php` | Chat 路由群組 |
| Create | `app/Http/Middleware/SetProjectContext.php` | 解析 project + 設定租戶 context |
| Create | `app/Http/Controllers/ChatController.php` | 兩端點：建立對話、發送訊息 |
| Create | `app/Chat/ChatService.php` | LLM 呼叫 + 訊息持久化 + usage 記錄 |
| Create | `app/Exceptions/ChatException.php` | Chat 錯誤（notConfigured / upstreamFailed） |
| Modify | `bootstrap/app.php` | 註冊 api 路由檔、`project.context` 別名、`ChatException` render |

## 測試策略

- `SetProjectContextTest`（Feature）——project 不存在 404、inactive 403、active 設定 GUC 後放行。
- `ChatControllerTest`（Feature，mock `Http`）——
  - 建立對話回傳 201 + `conversation_id`；
  - 發送訊息回傳 `reply`、user + assistant message 落庫、assistant `usage` 寫入；
  - cross-project conversation → 404；
  - 缺 `message` → 422；
  - inactive project → 403。
- `ChatServiceTest`（Feature，mock `Http`）——
  - 正常流程組出含 system constitution 的 messages 陣列、回傳 reply、寫入 usage；
  - null api key → `ChatException`（500 code）；
  - OpenAI 失敗 → `ChatException`（503 code）；
  - 回應缺 `choices` → `ChatException`。
- Http mock 比照 `EmbeddingServiceTest`；多租戶測試比照既有慣例（`ProjectContext` + factory）。

## 不在本切片範圍

- 第二層 Intent Guard（意圖預檢 LLM 呼叫，ADR 0003）。
- 三段式回覆（依 `max_retrieval_score` 的 High/Uncertain/Rejection，ADR 0004）。
- RAG 檢索注入對話（`RetrievalService` 串接）。
- 串流回覆（SSE）、rate limiting、PII 遮蔽。
