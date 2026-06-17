# 03 測試規範

> 本專案 [`01_methodology.md`](./01_methodology.md) 採 **測試驅動 (TDD)**：任何新的 AI 處理邏輯必須附帶 Feature Test，且**測試絕不消耗實際 Token**。

## 原則

- 注重「有效測試」：驗證真實業務行為,不為衝覆蓋率而測試。
- 重點覆蓋:**Service / Action 層**、**Chat API endpoints**、**安全層**與**多租戶隔離**。
- 整體覆蓋率目標:**80%**。
- **CI 不得呼叫真實 LLM / Embedding API**:一律 Mock,確保流程不消耗 Token、不受外部服務波動影響。

## 測試分層

**Feature Test（`tests/Feature/Api/`）**

每個 endpoint 至少覆蓋:

| 情境 | HTTP 狀態 |
|------|----------|
| Happy path | 200 / 201 |
| 未登入 / API Key 無效 | 401 |
| 存取他人 `project` 資源 | 403 |
| 輸入驗證失敗 | 422 |
| Token / 額度上限 | 403 / 429 |

**Unit Test（`tests/Unit/`）**

測試 Action / Service 業務邏輯,隔離外部依賴(LLM、向量檢索)。

## 領域必測項目(本專案特有)

對應各 ADR,以下為**不可省略**的測試:

| 主題 | 必測內容 | 對應 ADR |
|------|----------|----------|
| **多租戶隔離** | A 專案的查詢絕不可檢索到 B 專案的文件;缺少 `project_id` 時直接拒絕 | [0002](../decisions/0002-multi-tenant-rag-isolation.md) |
| **三層安全防禦** | 注入 / 越權 / 身分劫持的 prompt 須在對應層被攔截 | [0003](../decisions/0003-three-layer-security.md) |
| **三段式回覆** | 高分→作答、中間→標示不確定、低分→拒答不杜撰(以固定的 mock 分數驗證分支) | [0004](../decisions/0004-tiered-reply-by-similarity.md) |
| **Token 計費** | 每次模型調用都寫入 `usage` 紀錄 | [`00_core_mandates.md`](./00_core_mandates.md) |

## Mock 規範

```php
// LLM / Embedding API 呼叫 — 一律假回應，禁止打真實端點
Http::fake([
    'api.openai.com/*'    => Http::response(['choices' => [/* ... */]], 200),
    'api.anthropic.com/*' => Http::response(['content' => [/* ... */]], 200),
]);

// 向量檢索：以固定相似度分數驗證三段式回覆分支
// 例如回傳 max_retrieval_score = 0.92 / 0.55 / 0.10 分別測 High / Uncertain / Rejection

// DB 隔離（每個測試獨立資料庫狀態）
use RefreshDatabase;
```

> 若導入專屬的 `LlmClient` / `EmbeddingClient` 介面,優先以 **fake 實作**注入(比 `Http::fake` 更貼近介面契約),確保不外連。

## 不需測試的項目

- Model 的 `$casts`、`$fillable` 宣告。
- 單純查詢的 Repository(無業務邏輯)。
- Laravel 內建驗證規則本身。

## 執行指令

```bash
php artisan test                          # 全套
php artisan test tests/Feature/Api        # 單一模組
php artisan test --coverage --min=80      # 帶覆蓋率檢查（CI 用）
```

> 目前 repo 的 Node.js MCP 伺服器(`src/`)若需測試,依 `package.json` 的 test 腳本執行;同樣不得呼叫真實外部 API。

CI 強制:`php artisan test --coverage --min=80`,低於 80% 即失敗。