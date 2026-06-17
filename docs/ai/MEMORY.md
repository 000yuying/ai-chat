# Project Memory Center (專案記憶中樞)

## 📌 當前狀態 (Current State)
- **階段**：架構設計與開發準備 (Architectural Design Finished)
- **最新里程碑**：完成五份核心技術規格 (specs) 與開發規範 (ai mandates)。

## 🧠 核心技術決策 (Key Decisions)
1. **技術棧**：Laravel 13 + PHP 8.5 + PostgreSQL 18。
2. **身分識別**：全面採用 `UUIDv7` 確保排序效能與唯一性。
3. **RAG 模式**：多租戶隔離 (Multi-tenant) + 權重優先級檢索。
4. **安全防禦**：三層防禦架構（全局紅線 -> 意圖預檢 -> 身分定著）。
5. **回覆邏輯**：基於相似度分數的三段式回覆 (High Confidence / Uncertain / Rejection)。

## 🛠 已完成事項 (Completed)
- [x] 初始化 GitHub 倉庫。
- [x] 建立 MCP Google Docs 伺服器框架 (Node.js)。
- [x] 建立 `docs/specs/` 技術規格文件。
- [x] 建立 `docs/ai/` 開發規範與 Agent 指令。
- [x] 更新 `README.md` 專案願景。

## ⏩ 下一步計畫 (Next Steps)
1. **資料庫實作**：編寫 Laravel 13 遷移文件 (Migrations) 實作 `projects`, `documents`, `messages` 表。
2. **安全層開發**：實作 `GlobalRedlineMiddleware` 與 `IntentGuardService`。
3. **RAG 引擎**：開發基於 PG 18 的向量搜尋邏輯與權重處理。
4. **API 開發**：建立通用的 Chat API 進入點與 Token 計費邏輯。

## ⚠️ 已知問題與注意事項 (Notes)
- PHP 8.5 的 `|>` 管道運算子為開發重點，請確保代碼風格符合規範。
- 第三方串接的 API Key 系統需預留設計空間。
