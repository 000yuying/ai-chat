# AI-Chat Core Framework 🚀

這是一個基於 **Laravel 13**、**PHP 8.5** 與 **PostgreSQL 18** 打造的高效能、安全且可擴展的通用 AI 對話核心框架。

## 🌟 核心願景
本專案旨在建立一套「平台與專案分離」的 AI 底盤。核心系統負責處理 Token 計費、安全防禦、API 認證與 RAG 向量檢索；個別業務專案（如：旅遊助手、健康顧問）僅需透過配置專屬的「憲法提示詞」與「知識文件」即可快速開案。

## 🛠 技術棧
- **Backend:** Laravel 13 (Native UUIDv7, Queue, RLS)
- **Runtime:** PHP 8.5 (Pipe Operator `|>`, `#[NoDiscard]`)
- **Database:** PostgreSQL 18 (pgvector HNSW Index, Row Level Security)
- **API 文件:** l5-swagger (OpenAPI 3.0, PHP 8 Attributes)

## ✅ 已完成功能

### 多租戶基礎 (2026-06-17)
- 雙連線機制：migration 走 `pgsql_owner`；runtime 走 `app_user`（非 superuser，RLS 生效）
- `ProjectContext` singleton 設定 `app.current_project_id` GUC
- `BelongsToProject` trait 提供應用層 scope
- `conversations` / `messages` 表 + RLS policy（NULLIF 守衛 + WITH CHECK 防跨租戶寫入）

### Chat API Core (2026-06-22)
- `POST /api/projects/{project}/conversations` — 建立對話
- `POST /api/projects/{project}/conversations/{conversation}/messages` — 送出訊息並取得 AI 回覆
- OpenAI SDK 串接，usage Token 記錄

### RAG Embedding 生成 (2026-06-22)
- `documents` / `document_chunks` 表（`vector(1536)` + HNSW index）
- `project_document` pivot（priority 欄位，EXISTS 子查詢隔離）
- `EmbeddingStatus` Enum 狀態機（`pending` → `processing` → `completed` / `failed`）
- `GenerateDocumentEmbeddingsJob` Queue 非同步處理

### Document Ingestion API (2026-06-23)
- `POST /api/projects/{project}/documents` — 上傳文件並觸發 embedding
- `GET /api/projects/{project}/documents/{document}` — 查詢 embedding 狀態

### 三段式回覆 (ADR 0004, 2026-06-23)
- 依 pgvector 相似度分數自動分流：RAG 注入 / 一般對話 / 超出範疇告知
- `RagRetriever` 帶入 `project_id` 強制隔離檢索

### 三層 AI 安全防禦 (ADR 0003, 2026-06-23)
- **第一層 GlobalGuardian**：全局紅線，攔截絕對禁止的惡意請求
- **第二層 IntentGuard**：意圖預檢，偵測 prompt injection / 越權企圖
- **第三層 IdentityAnchoring**：身分定著，System Prompt 注入角色憲法防止角色扮演攻擊

### PII 遮蔽 + Output Sanitization (2026-06-23)
- `PiiMaskingService`：遮蔽送出 LLM 前的用戶 PII（姓名、電話、Email、身份證）
- `OutputSanitizerService`：攔截 LLM 回覆中的 anchor leak 與惡意關鍵字
- `ChatService` 整合全鏈路 PII 保護

## 🚀 快速開始

> **前置需求**：本機已安裝並啟動 Docker。其餘（PHP 8.5 / PG 18 / Redis）皆跑在容器內，本機**不需要**安裝 PHP。

```bash
# 1. 複製環境變數
cp .env.example .env

# 2. Bootstrap vendor（先有蛋問題）
#    Sail 本身位於 vendor/，全新 clone 時還沒有它，無法直接用 ./vendor/bin/sail。
#    先用官方 composer image 把依賴裝出來（--no-scripts 跳過需要 PHP 8.5 的腳本）：
docker run --rm -v "$(pwd)":/app -w /app composer:2 install --ignore-platform-reqs --no-scripts

# 3. 啟動容器（首次會 build PHP 8.5 image，需數分鐘）
WWWGROUP=$(id -g) WWWUSER=$(id -u) ./vendor/bin/sail up -d --build

# 4. 補跑 composer 腳本（package discovery）並產生 APP_KEY
./vendor/bin/sail composer run-script post-autoload-dump
./vendor/bin/sail artisan key:generate

# 5. 建立資料表
./vendor/bin/sail artisan migrate

# 6. 灌入基本範例資料（3 個示範專案：旅遊 / 法律 / 健康飲食）
./vendor/bin/sail artisan db:seed

# 7. 執行測試（138 tests，全綠）
./vendor/bin/sail artisan test
```

啟動後：

- App：<http://localhost>（`GET /` 應回 200）
- API 文件（Swagger）：<http://localhost/api/documentation>
- 查看 seed 出的專案 ID：`./vendor/bin/sail artisan tinker --execute="App\Models\Project::all(['id','name'])->each(fn(\$p)=>print(\$p->id.'  '.\$p->name.PHP_EOL));"`

> **DB 雙連線**：runtime 走 `app_user`（RLS 生效）、migration 走 owner。本機 Sail 以 `app_user` 作為 bootstrap superuser，故 `.env` 的 `DB_OWNER_*` 已預設指向 `app_user/app_secret`，無需另建 `sail` 角色。Production 的角色拓樸見 [`docker/production/`](./docker/production/)。
>
> **AI 功能**：`OPENAI_API_KEY` 留空時，DB / 遷移 / 多數測試仍可運作；實際對話與 embedding 才需要填入金鑰。

## 📂 專案文檔結構

### 🤖 AI 指令與規範 (`docs/ai/`)
- [00. 核心規範](./docs/ai/00_core_mandates.md) — 開發者與 AI 代理的行為準則
- [01. 開發方法論](./docs/ai/01_methodology.md) — 如何擴展與維護本框架
- [02. Agent 移交規範](./docs/ai/02_agent_handoff.md) — 多 Agent 協作的接入 / 執行 / 完成流程
- [03. 測試規範](./docs/ai/03_testing.md) — TDD、Mock LLM、領域必測項目
- [04. 部署](./docs/ai/04_deployment.md) — Production 架構、環境變數、CI/CD

> 多 Agent 統一入口見根目錄 [`AGENTS.md`](./AGENTS.md)；架構決策見 [`docs/decisions/`](./docs/decisions/)；人類協作者規範見 [`CONTRIBUTING.md`](./CONTRIBUTING.md)。

### 📋 技術規格與設計 (`docs/specs/`)
- [00. 架構總覽](./docs/specs/00_Architecture_Overview.md) — 多租戶核心設計
- [01. 資料庫設計](./docs/specs/01_Database_Schema.md) — PG 18 UUIDv7 與向量表結構
- [02. 提示詞安全](./docs/specs/02_AI_Prompt_Safety.md) — 注入防禦與 Token 限縮
- [03. RAG 實作細節](./docs/specs/03_RAG_Implementation.md) — PHP 8.5 處理管道
- [04. 資安加固](./docs/specs/04_Security_Hardening.md) — AI 特有漏洞防護

## 📄 授權
[MIT License](LICENSE)