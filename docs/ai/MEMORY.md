# Project Memory Center (專案記憶中樞)

> **本檔是低頻更新的「穩定快照」。** 每次任務的流水紀錄請**新增**至 [`progress/`](./progress/)（append-only,避免並發衝突）；不變的決策理由見 [`docs/decisions/`](../decisions/)。

## 📌 當前狀態 (Current State)
- **階段**：RAG 檢索核心完成,進入 embedding 生成 (RAG Retrieval Core Done)
- **最新里程碑**：完成 RAG 檢索核心切片 —— `pgvector/pgvector` 套件 + `DocumentChunk.embedding` Vector cast + `RetrievalService`(cosine 相似度 + priority 加權排序,租戶隔離靠 RLS 自動),全套 33 測試綠。
- **實作現況**：已收斂為 Laravel 13 框架（移除 pivot 前的 Node MCP 遺留）。
- **多租戶機制**：runtime 以 `app_user`（非-superuser）連線 → RLS 生效；migration 走 `pgsql_owner`（sail）。`ProjectContext` 設定 `app.current_project_id` GUC；`BelongsToProject` trait 提供應用層 scope。共享資源(documents/chunks)經 `project_document` pivot 的 EXISTS 子查詢隔離。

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
1. **embedding 生成切片**：chunking + embedding API client（provider 抽象）+ 非同步 Queue job 寫入 `document_chunks.embedding`（`#[NoDiscard]`）；含 query 文字→向量。
2. **安全層開發**：實作 `GlobalRedlineMiddleware` 與 `IntentGuardService`（`global_redlines` 走 Redis）。
3. **API 開發**：建立通用的 Chat API 進入點、從請求解析專案（串 `ProjectContext` middleware）與 Token 計費邏輯。
4. **三段式回覆**：依 `max_retrieval_score`（已由 `RetrievalService::maxScore` 提供）的 High/Uncertain/Rejection 回覆邏輯（ADR 0004）。

## ⚠️ 已知問題與注意事項 (Notes)
- PHP 8.5 的 `|>` 管道運算子為開發重點,請確保代碼風格符合規範。
- 第三方串接的 API Key 系統需預留設計空間。

## 📜 歷史進度
完整工作日誌見 [`progress/`](./progress/)。