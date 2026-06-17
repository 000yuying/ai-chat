# AI-Chat Core Framework 🚀

這是一個基於 **Laravel 13**、**PHP 8.5** 與 **PostgreSQL 18** 打造的高效能、安全且可擴展的通用 AI 對話核心框架。

## 🌟 核心願景
本專案旨在建立一套「平台與專案分離」的 AI 底盤。核心系統負責處理 Token 計費、安全防禦、API 認證與 RAG 向量檢索；個別業務專案（如：旅遊助手、健康顧問）僅需透過配置專屬的「憲法提示詞」與「知識文件」即可快速開案。

## 🛠 技術棧 (2026 June Spec)
*   **Backend:** Laravel 13 (Native UUIDv7, Async I/O)
*   **Runtime:** PHP 8.5 (Pipe Operator `|>`, `#[NoDiscard]`)
*   **Database:** PostgreSQL 18 (pgvector HNSW Index, RLS 隔離)

## 📂 專案文檔結構

### 🤖 AI 指令與規範 (`docs/ai/`)
*   [00. 核心規範](./docs/ai/00_core_mandates.md) - 開發者與 AI 代理的行為準則。
*   [01. 開發方法論](./docs/ai/01_methodology.md) - 如何擴展與維護本框架。
*   [02. Agent 移交規範](./docs/ai/02_agent_handoff.md) - 多 Agent 協作的接入 / 執行 / 完成流程。
*   [03. 測試規範](./docs/ai/03_testing.md) - TDD、Mock LLM、領域必測項目。
*   [04. 部署](./docs/ai/04_deployment.md) - Production 架構、環境變數、CI/CD。

> 多 Agent 統一入口見根目錄 [`AGENTS.md`](./AGENTS.md);架構決策見 [`docs/decisions/`](./docs/decisions/);人類協作者規範見 [`CONTRIBUTING.md`](./CONTRIBUTING.md)。

### 📋 技術規格與設計 (`docs/specs/`)
*   [00. 架構總覽](./docs/specs/00_Architecture_Overview.md) - 多租戶核心設計。
*   [01. 資料庫設計](./docs/specs/01_Database_Schema.md) - PG 18 UUIDv7 與向量表結構。
*   [02. 提示詞安全](./docs/specs/02_AI_Prompt_Safety.md) - 注入防禦與 Token 限縮。
*   [03. RAG 實作細節](./docs/specs/03_RAG_Implementation.md) - PHP 8.5 處理管道。
*   [04. 資安加固](./docs/specs/04_Security_Hardening.md) - AI 特有漏洞防護。

## 🚀 快速開始
*(本專案目前處於架構開發階段，具體實作程式碼將於近期更新)*

1. 複製環境變數範本：
   ```bash
   cp .env.example .env
   ```
2. 安裝依賴 (預計)：
   ```bash
   composer install
   php artisan migrate
   ```

## 📄 授權
[MIT License](LICENSE)
