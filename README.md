# AI-Chat Core Framework 🚀

這是一個基於 **Laravel 13**、**PHP 8.5** 與 **PostgreSQL 18** 打造的高效能、安全且可擴展的通用 AI 對話核心框架。

## 🌟 核心願景
本專案旨在建立一套「平台與專案分離」的 AI 底盤。核心系統負責處理 Token 計費、安全防禦、API 認證與 RAG 向量檢索；個別業務專案（如：旅遊助手、健康顧問）僅需透過配置專屬的「憲法提示詞」與「知識文件」即可快速開案。

## 🛠 技術棧 (2026 June Spec)
*   **Backend:** Laravel 13 (Native UUIDv7, Async I/O)
*   **Runtime:** PHP 8.5 (Pipe Operator `|>`, `#[NoDiscard]`)
*   **Database:** PostgreSQL 18 (pgvector HNSW Index, RLS 隔離)
*   **Queue:** Laravel Horizon + Redis

## ✨ 關鍵特性
*   **多租戶 RAG 隔離**：支援跨專案知識共享與權限物理隔離。
*   **三層安全防禦**：全局紅線攔截、意圖預檢守衛、身分定著指令。
*   **Token 成本保護**：自動化對話摘要壓縮 (Context Pruning) 與精確計費熔斷。
*   **三段式回覆體驗**：根據檢索信心分數自動切換 AI 語氣，提升品牌信任度。

## 📂 專案文檔
詳細的架構設計與實作規範請參閱 `docs/` 目錄：
*   [01. 架構總覽](./docs/01_Architecture_Overview.md) - 多租戶核心設計。
*   [02. 資料庫設計](./docs/02_Database_Schema.md) - PG 18 UUIDv7 與向量表結構。
*   [03. 提示詞安全](./docs/03_AI_Prompt_Safety.md) - 注入防禦與 Token 限縮。
*   [04. RAG 實作細節](./docs/04_RAG_Implementation.md) - PHP 8.5 處理管道。
*   [05. 資安加固](./docs/05_Security_Hardening.md) - AI 特有漏洞防護。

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
