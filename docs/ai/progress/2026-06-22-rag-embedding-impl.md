# 2026-06-22 RAG Embedding 生成切片實作

## 完成事項

實作了完整的 embedding 生成鏈路，共 8 個 commit（含 review 修正），46 tests 全綠。

### 新增檔案

| 檔案 | 說明 |
|------|------|
| `database/migrations/2026_06_22_013340_add_openai_api_key_to_projects.php` | `projects` 加 `openai_api_key` TEXT NULLABLE |
| `app/Exceptions/EmbeddingException.php` | `final class extends RuntimeException` |
| `app/Rag/EmbeddingService.php` | chunking（512 words）+ OpenAI HTTP + DB transaction + embedQuery |
| `app/Jobs/GenerateDocumentEmbeddingsJob.php` | `$tries=3`，null key 永久 fail（`$this->fail()`） |
| `app/Console/Commands/RagEmbedCommand.php` | `rag:embed {document_id} {project_id}` 同步補跑 |
| `tests/Feature/EmbeddingServiceTest.php` | 6 tests（Http mock）|
| `tests/Feature/GenerateDocumentEmbeddingsJobTest.php` | 4 tests |
| `tests/Feature/RagEmbedCommandTest.php` | 3 tests |

### 修改檔案

- `app/Models/Project.php` — `openai_api_key` 加入 `$fillable` + `encrypted` cast

## 關鍵設計決定

- **per-project API key**：`projects.openai_api_key` 用 Laravel `encrypted` cast，加解密透明
- **DB transaction**：`chunkAndEmbed` 整個操作包在 transaction，避免 partial embedding 狀態
- **null key 永久 fail**：`GenerateDocumentEmbeddingsJob` 在 null key 時呼叫 `$this->fail()` + return，不消耗 3 次重試配額
- **payload 防禦**：`callOpenAI` 驗證 `$data['data'][0]['embedding']` 存在，否則拋 `EmbeddingException`
- **RLS 測試**：測試需補 `project_document` pivot + `app.current_project_id` GUC，與 `RetrievalServiceTest` 慣例一致

## Tech Debt（已記錄，不阻擋）

- `EmbeddingService` 每個 chunk 各發一次 HTTP，未使用 OpenAI batch API（`input: array`）
- `attachDocument` helper 使用 `Str::uuid()`（v4）而非 UUIDv7

## 下一步

安全層：`GlobalRedlineMiddleware` + `IntentGuardService`（`global_redlines` 走 Redis）

---

# 2026-06-22 Global Redline 安全層實作

## 完成事項

實作 ADR 0003 第一層「全局紅線」，共 4 個 commit，58 tests 全綠。

### 新增檔案

| 檔案 | 說明 |
|------|------|
| `config/redlines.php` | 關鍵字 source of truth（初始空陣列） |
| `app/Security/RedlineService.php` | Redis SET check/sync，fail-open，sync try/catch |
| `app/Http/Middleware/GlobalRedlineMiddleware.php` | api group 攔截，message 欄位，403 |
| `app/Console/Commands/RedlineSyncCommand.php` | `redline:sync` config → Redis |

### 修改檔案

- `bootstrap/app.php` — Middleware 掛 api group

### 關鍵設計決定

- Redis key `'global_redlines'`（SET），關鍵字全部小寫
- `check()` fail-open（Redis 例外 → false + Log::warning）
- `sync()` try/catch，`del` + `sadd` 原子包裹，失敗拋 `RuntimeException`
- `message` 欄位缺失或空字串直接放行

## 下一步

Chat API 開發（進入點 + ProjectContext middleware + Token 計費）+ Intent Guard（第二層安全）
