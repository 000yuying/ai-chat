# Intent Guard 第二層安全設計

**日期：** 2026-06-22
**狀態：** 已確認，待實作

## 背景

依 ADR 0003 三層 AI 安全防禦，本切片實作第二層「意圖預檢（Intent Guard）」。在請求進入主 LLM（與後續 RAG）之前，用低成本模型 `gpt-4o-mini` 判定使用者意圖是否落在專案的服務範疇內，過濾越權與離題誘導。非業務請求直接回傳專案自定義的拒絕訊息，省下主 LLM 的 token。

第一層 Global Redline（`GlobalRedlineMiddleware`）已完成；第三層 Identity Anchoring 與 RAG 檢索注入留待後續切片。

## 決策摘要

| 項目 | 決定 |
|------|------|
| 範疇來源 | 新增 `projects.domain_scope` 欄位（服務範疇描述） |
| 分類模型 | `gpt-4o-mini`，OpenAI JSON mode（`response_format: json_object`） |
| 分類輸入 | 僅最新一句 user message（ADR：預檢層盡量輕量） |
| 失敗模式 | **Fail-closed**：分類失敗/格式異常 → `ChatException::upstreamFailed()`（503） |
| 範疇外行為 | 回傳 `rejection_tone` 當一般 reply（200），雙存 user + rejection，不呼叫主 LLM |
| 整合點 | `ChatService::send()` 在持久化與主 LLM 呼叫之前先預檢 |
| 元件位置 | `app/Security/IntentGuardService.php`（與 `RedlineService` 同列） |

## 架構概覽

```
ChatService::send($conversation, $userMessage)
    │
    ├── config guard：api_key / constitution / domain_scope / rejection_tone 任一空 → notConfigured (500)
    │
    ├── IntentGuardService::isInScope($userMessage)
    │       ├── gpt-4o-mini（JSON mode）分類 → {"in_scope": bool}
    │       ├── 失敗 / 格式異常 → ChatException::upstreamFailed() (503，fail-closed)
    │       └── Log::info('intent_guard.usage', ...)
    │
    ├── in_scope === false（範疇外）
    │       ├── persist user message
    │       ├── persist assistant message（content = rejection_tone）
    │       ├── Log::info('chat.rejected', ...)
    │       └── return rejection_tone        ← 不呼叫主 LLM
    │
    └── in_scope === true（範疇內）
            └── 維持現狀：persist user → buildMessages → 主 LLM → persist assistant(usage) → return reply
```

## 元件說明

### Schema：`projects.domain_scope`

新增 migration（`add_domain_scope_to_projects`）：

```php
$table->text('domain_scope')->default('')->comment('服務範疇描述（Intent Guard 判定依據）');
```

- 與既有 `constitution`、`rejection_tone`（皆 `TEXT NOT NULL DEFAULT ''`）同型。
- `Project` model：`domain_scope` 加入 `$fillable`。
- `ProjectFactory`：`domain_scope` 預設給一段範疇描述（使既有測試的 project 預設可通過預檢）。

### `IntentGuardService`

```php
namespace App\Security;

class IntentGuardService
{
    private const MODEL = 'gpt-4o-mini';

    public function __construct(private readonly Project $project) {}

    #[\NoDiscard]
    public function isInScope(string $userMessage): bool {}
}
```

**`isInScope()` 邏輯：**

1. 組分類提示詞（template 常數，注入 `$project->domain_scope`）：
   ```
   system: You are a strict intent classifier. Decide whether the user's
           message falls within this service scope.
           Service scope: {domain_scope}
           Respond ONLY with JSON: {"in_scope": true} or {"in_scope": false}.
   user:   {userMessage}
   ```
2. `Http::withToken($project->openai_api_key)->post('https://api.openai.com/v1/chat/completions', [...])`，payload 含 `'model' => 'gpt-4o-mini'`、`'messages' => [...]`、`'response_format' => ['type' => 'json_object']`。
3. `$response->failed()` → `throw ChatException::upstreamFailed()`。
4. 解析 `choices[0].message.content` 為 JSON；若不是合法 JSON、或缺 `in_scope` 布林 → `throw ChatException::upstreamFailed()`（fail-closed）。
5. `Log::info('intent_guard.usage', ['project_id' => ..., 'model' => self::MODEL, 'usage' => $data['usage'] ?? []])`。
6. 回傳 `(bool) $data['in_scope']`（取自解析後的 content JSON）。

**職責邊界**：只回答「在不在範疇內」的布林，不碰持久化、不碰拒絕訊息（由 `ChatService` 決定）。比照 `ChatService`/`EmbeddingService` 的 `Http::withToken` + model 寫死 + `#[\NoDiscard]` 慣例。

### `ChatService` 整合

建構子加入可選的 `IntentGuardService` 注入（便於測試隔離）：

```php
public function __construct(
    private readonly Project $project,
    private readonly ?IntentGuardService $intentGuard = null,
) {}
```

`send()` 修改：

1. config guard 擴充為四項任一為空即 `notConfigured()`：`openai_api_key`、`constitution`、`domain_scope`、`rejection_tone`。
   - 加入 `domain_scope`：無範疇描述無法預檢。
   - 加入 `rejection_tone`：範疇外要回傳它，空字串會回空回覆；啟用 Intent Guard 的 project 必須有拒絕訊息。
2. 意圖預檢（在任何持久化之前）：
   ```php
   $guard = $this->intentGuard ?? new IntentGuardService($this->project);
   if (! $guard->isInScope($userMessage)) {
       // 範疇外
       $conversation->messages()->create(['role' => MessageRole::User, 'content' => $userMessage]);
       $conversation->messages()->create(['role' => MessageRole::Assistant, 'content' => (string) $this->project->rejection_tone]);
       Log::info('chat.rejected', ['project_id' => $this->project->id]);

       return (string) $this->project->rejection_tone;
   }
   ```
3. 範疇內：維持現狀（persist user → buildMessages → 主 LLM → persist assistant 含 usage → log usage → return reply）。

> **預檢在持久化之前**：若 guard 丟 503，對話不會留下孤兒 user message；範疇外才雙存 user + rejection。

## 錯誤處理

| 情境 | 處理 | 狀態碼 |
|------|------|--------|
| `domain_scope` / `rejection_tone` / `constitution` / `api_key` 任一為空 | config guard → `notConfigured()` | 500 |
| 意圖分類 API 失敗 | `upstreamFailed()`（fail-closed） | 503 |
| 意圖分類回應非 JSON / 缺 `in_scope` | `upstreamFailed()`（fail-closed） | 503 |
| 意圖判定為範疇外 | 回 `rejection_tone` | 200 |
| 主 LLM 失敗（範疇內路徑） | `upstreamFailed()`（既有行為） | 503 |

## 資料寫入

- **範疇外**：persist user message（`role=user`）+ assistant message（`role=assistant`, `content=rejection_tone`, `usage=null`）。
- **範疇內**：維持現狀（user + assistant 含 OpenAI usage）。
- Intent Guard 分類呼叫的 usage 只 `Log`（`intent_guard.usage`），不落庫——與 `embedding.usage` 一致（無對應 message row）。

## 新增/修改檔案

| 動作 | 檔案 | 職責 |
|------|------|------|
| Create | `database/migrations/..._add_domain_scope_to_projects.php` | `projects.domain_scope` 欄位 |
| Create | `app/Security/IntentGuardService.php` | gpt-4o-mini 意圖分類（布林） |
| Modify | `app/Models/Project.php` | `domain_scope` 加入 `$fillable` |
| Modify | `database/factories/ProjectFactory.php` | `domain_scope` 預設值 |
| Modify | `app/Chat/ChatService.php` | guard 擴充 + 意圖預檢整合 + 範疇外雙存 |

## 測試策略

- **`IntentGuardServiceTest`**（Feature，Http mock）：
  - in_scope `true` / `false` 正確解析；
  - payload 含 `domain_scope` 與 `response_format: json_object`（`Http::assertSent`）；
  - API 失敗（500）→ `ChatException`；
  - 回應非 JSON / 缺 `in_scope` → `ChatException`；
  - `Log::info('intent_guard.usage', ...)`。
- **`ChatServiceTest`**（注入 mock `IntentGuardService`，不打真 HTTP 於 guard）：
  - in-scope → 走主 LLM、回 reply（既有測試補注入回傳 `true` 的 mock guard）；
  - out-of-scope（mock 回 `false`）→ user + rejection 雙存、回 `rejection_tone`、主 LLM 未被呼叫（`Http::assertNotSent` 對 chat completions）；
  - domain_scope / rejection_tone 空 → `ChatException`（500）。
- **`ChatApiTest`**（E2E）：用 body-inspecting `Http::fake` 閉包區分分類呼叫（body 含 `intent classifier`）與對話呼叫，驗證 in-scope 正常回覆、out-of-scope 回 `rejection_tone`。

## 不在本切片範圍

- 第三層 Identity Anchoring（system prompt 身分固化）。
- RAG 檢索注入對話（`RetrievalService` 串接）。
- 對話壓縮摘要（spec 02 第 3 節）、Token 頻率限流。
- 將 Intent Guard 的 usage 落庫（目前只 Log）。
