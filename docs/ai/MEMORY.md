# Project Memory Center (專案記憶中樞)

> **本檔是低頻更新的「穩定快照」。** 每次任務的流水紀錄請**新增**至 [`progress/`](./progress/)（append-only,避免並發衝突）；不變的決策理由見 [`docs/decisions/`](../decisions/)。

## 📌 當前狀態 (Current State)
- **階段**：架構設計與開發準備 (Architectural Design Finished)
- **最新里程碑**：完成五份核心技術規格 (specs)、開發規範 (ai mandates) 與多 Agent 協作結構。
- **實作現況 vs 願景**：目前 repo 為 Node.js/TypeScript MCP Google Docs 伺服器（`src/`）；`docs/specs/` 描述的 Laravel/PHP 框架為**目標願景**,尚未開始實作。

## 🧠 核心技術決策 (Key Decisions)
> 完整背景與取捨見各 ADR。

| # | 決策 | ADR |
|---|------|-----|
| 1 | 全面採用 UUIDv7 作為主鍵 | [0001](../decisions/0001-use-uuidv7.md) |
| 2 | RAG 多租戶隔離 + 權重優先級檢索 | [0002](../decisions/0002-multi-tenant-rag-isolation.md) |
| 3 | 三層 AI 安全防禦(全局紅線 → 意圖預檢 → 身分定著) | [0003](../decisions/0003-three-layer-security.md) |
| 4 | 基於相似度分數的三段式回覆 | [0004](../decisions/0004-tiered-reply-by-similarity.md) |
| 5 | 技術棧:Laravel 13 + PHP 8.5 + PG 18 | [0005](../decisions/0005-tech-stack.md) |

## ⏩ 下一步計畫 (Next Steps)
1. **資料庫實作**：編寫 Laravel 13 遷移文件 (Migrations) 實作 `projects`, `documents`, `messages` 表。
2. **安全層開發**：實作 `GlobalRedlineMiddleware` 與 `IntentGuardService`。
3. **RAG 引擎**：開發基於 PG 18 的向量搜尋邏輯與權重處理。
4. **API 開發**：建立通用的 Chat API 進入點與 Token 計費邏輯。

## ⚠️ 已知問題與注意事項 (Notes)
- PHP 8.5 的 `|>` 管道運算子為開發重點,請確保代碼風格符合規範。
- 第三方串接的 API Key 系統需預留設計空間。

## 📜 歷史進度
完整工作日誌見 [`progress/`](./progress/)。