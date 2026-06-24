# 2026-06-24 — Code Review 全面修正

## 任務範疇
針對 Laravel 13 + PHP 8.5 全專案程式碼品質 review（21 個 findings）逐一修正，並讓測試從 103 支回升至 138 支全綠。

## 已完成事項

### Critical 修正
- **Rate Limiting**：`routes/api.php` 加入全域 `throttle:60,1`；`POST /messages` 額外套用 `throttle:10,1`，防止有效 UUID 耗盡 OpenAI 配額。
- **RLS 連線保障**：`AppServiceProvider` 明確將 `ProjectContext` 綁定至 `pgsql` 連線；production 環境加入 RuntimeException 斷言（`DB_CONNECTION` 必須為 pgsql），防止 RLS 靜默失效。

### High 修正
- **`declare(strict_types=1)` 補齊**：`app/Http/Controllers/Controller.php`、`app/Models/User.php`。
- **ChatService rejection 重構**：
  - 抽出私有方法 `getRejectionTone(): string`，加入 fallback `'很抱歉，此問題超出服務範疇，我無法為您提供相關回答。'`。
  - `content_filter` 分支補齊 `usage`、`max_retrieval_score` 欄位，防止 NOT NULL DB 異常。
- **UUID 驗證**：`ChatController::sendMessage()` 與 `DocumentController::show()` 加入 `abort_unless(Str::isUuid(...), 404)`，防止非 UUID 輸入觸發 500。
- **Redline 多字詞組支援**：改用 `Redis::smembers()` 取全部關鍵字 + `str_contains()` 子字串匹配，「製作炸彈」等多字詞組不再可繞過。
- **GenerateDocumentEmbeddingsJob**：`projects` 表無 RLS，改回用預設連線查詢，解決測試環境兩個 DB connection transaction 隔離導致的 `No query results` 問題。

### Medium 修正
- **`#[NoDiscard]`**：`ProjectContext::currentId()` 標注，防止呼叫端靜默丟棄 RLS 關鍵回傳值。

### Migration
- 新增 `2026_06_24_000001_grant_app_user_permissions_on_failed_jobs.php`，持久化 `failed_jobs_id_seq` 的 `USAGE, SELECT` 權限，確保新環境部署後 Queue worker 可正常記錄失敗 job。

### 測試修正（配合架構調整）
| 測試檔 | 修正內容 |
|--------|---------|
| `RedlineServiceTest` | mock 從 `sismember` 改為 `smembers` |
| `GenerateDocumentEmbeddingsJobTest` | constructor 改傳 `$document->id`, `$project->id` 字串 |
| `IntentGuardServiceTest` | model 字串更新為 `gpt-4.1-nano` |
| `DocumentChunkEmbeddingTest` / `RagRlsIsolationTest` / `RetrievalServiceTest` | 原始 SQL insert 補 `source` 欄位（documents 表 NOT NULL）|

## 測試結果
- 修正前：103 tests，97 passed，6 failed/error
- 修正後：**138 tests，138 passed** ✅

## 修改檔案
- `app/Chat/ChatService.php`
- `app/Http/Controllers/ChatController.php`
- `app/Http/Controllers/Controller.php`
- `app/Http/Controllers/DocumentController.php`
- `app/Jobs/GenerateDocumentEmbeddingsJob.php`
- `app/Models/User.php`
- `app/Providers/AppServiceProvider.php`
- `app/Security/RedlineService.php`
- `app/Tenancy/ProjectContext.php`
- `routes/api.php`
- `database/migrations/2026_06_24_000001_grant_app_user_permissions_on_failed_jobs.php`（新增）
- `tests/Feature/DocumentChunkEmbeddingTest.php`
- `tests/Feature/GenerateDocumentEmbeddingsJobTest.php`
- `tests/Feature/IntentGuardServiceTest.php`
- `tests/Feature/RagRlsIsolationTest.php`
- `tests/Feature/RetrievalServiceTest.php`
- `tests/Unit/RedlineServiceTest.php`

## Git Commit
`c22a704` fix(security): 全面修正 code review 發現的 critical/high/medium 問題

## 尚未處理（留待後續）
- Mock 策略重構（SecurityQaTest 依賴 system prompt 字串，需引入 IntentGuard interface）
- IntentResult Enum（區分 OutOfScope vs Blocked）
- Form Request / API Resource 引入
- PHP 8.5 `|>` pipe operator 示範
- RetrievalService constructor promotion（低優先）

---

## 補充（同日 — Low/Info 修正）

**Git Commit**: `e9d7fe7` feat(quality): Low/Info code review 修正 — config 化、Events、pipe operator

### Low 修正
- **`config/ai.php` 新增**：`chat_model`、`embedding_model`、`identity_anchor_head/tail`，三個 AI 相關設定值從 hardcoded 移至 env-backed config。
- **EmbeddingService**：model 改讀 `config('ai.embedding_model')`。
- **ChatService**：model 改讀 `config('ai.chat_model')`（同步修正殘留的 `gpt-4o-mini` → `gpt-4.1-nano`）。
- **IdentityAnchor**：新增 `head()`/`tail()` 靜態方法（config 覆寫，空值 fallback 至常數），`buildMessages()` 改呼叫這兩個方法。

### Info 修正 — PHP 8.5 pipe operator 示範
- `IdentityAnchor::wrap()` 示範 `|>` pipe：`$constitution |> (fn($c) => trim($c)) |> (fn($c) => self::head().$c.self::tail())`。
- `buildMessages()` 改呼叫 `IdentityAnchor::wrap($constitution)` — pipe 邏輯封裝於此。

### Info 修正 — Event/Observer
- 新增 `app/Events/MessageSent.php`（`projectId`, `model`, `usage`）
- 新增 `app/Events/MessageRejected.php`（`projectId`, `reason`, `ragScore`）
- 新增 `app/Listeners/LogChatEventListener.php`（`handleSent` + `handleRejected`）
- `AppServiceProvider::boot()` 登錄 event → listener 綁定
- `ChatService`：4 處 `Log::info/warning` 全部改為 `MessageRejected::dispatch()` / `MessageSent::dispatch()`，副作用分離

### 測試修正
- `ChatServiceTest`：`test_send_logs_usage` → `test_send_dispatches_message_sent_event`（改用 `Event::spy()`）
- `ChatServiceTest`：`test_send_rag_rejection_logs_rag_rejected` → `test_send_rag_rejection_dispatches_message_rejected_event`（改用 `Event::spy()`）
- **138 tests，全部通過** ✅

### 修改檔案
- `config/ai.php`（新增）
- `app/Events/MessageSent.php`（新增）
- `app/Events/MessageRejected.php`（新增）
- `app/Listeners/LogChatEventListener.php`（新增）
- `app/Security/IdentityAnchor.php`
- `app/Rag/EmbeddingService.php`
- `app/Chat/ChatService.php`
- `app/Providers/AppServiceProvider.php`
- `tests/Feature/ChatServiceTest.php`
