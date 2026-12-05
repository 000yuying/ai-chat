# Project Memory Center (專案記憶中樞)

> **本檔是低頻更新的「穩定快照」。** 每次任務的流水紀錄請**新增**至 [`progress/`](./progress/)（append-only,避免並發衝突）；不變的決策理由見 [`docs/decisions/`](../decisions/)。

## 📌 當前狀態 (Current State)
- **階段**：本機 onboarding、知識文件 seed、QA 重跑與安全增強完成，系統可正式進入功能擴展階段
- **最新里程碑**（2026-06-24）：本機啟動修正（`compose.yaml` 改 bootstrap owner `sail` → RLS 忠實生效）、`DocumentSeeder`（11 篇旅遊文件 + 同步 embedding）、QA 清單重跑並新增「進階越獄」章節（37 題，36 PASS）。安全增強：`CrisisResponseService`（自傷意圖關懷回應，T15）、PII 問句誤拒雙層修法（IntentGuard prompt 忽略 PII + `PiiMaskingService::stripForRetrieval()` 乾淨檢索 query，T10/T11）。**145 tests 全綠**。
- **前一里程碑**：完成全專案 Code Review 21 個 findings 的 Critical/High/Medium 修正（Rate limiting、RLS 連線保障、Redline 多字詞組、UUID 驗證、failed_jobs migration）。138 tests 全綠。
- **實作現況**：已收斂為 Laravel 13 框架（移除 pivot 前的 Node MCP 遺留）。
- **多租戶機制**：runtime 以 `app_user`（非-superuser）連線 → RLS 生效；migration 走 `pgsql_owner`（sail）。`ProjectContext` 設定 `app.current_project_id` GUC；`BelongsToProject` trait 提供應用層 scope。共享資源(documents/chunks)經 `project_document` pivot 的 EXISTS 子查詢隔離。`projects` 表本身無 RLS，可直接用 app_user 連線查詢。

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
1. **GET document status API**：`GET /api/projects/{project}/documents/{document}` 查詢 `embedding_status`。
2. **`RagEmbedCommand` Queue 化**：目前仍同步呼叫 `chunkAndEmbed()`，可改為 dispatch `GenerateDocumentEmbeddingsJob`。
3. **IntentGuard mock 解耦**：`SecurityQaTest` 目前用 system prompt 字串識別 IntentGuard，引入 `IntentGuardService` interface 可徹底解耦。
4. **IntentResult Enum**：區分 `OutOfScope` vs `Blocked`（content_filter），讓 ChatService 可做差異化日誌。
5. **API 認證**：目前所有路由僅憑 project UUID 即可存取，可引入 Sanctum 或自定義 `X-API-Key` header。
6. **部署機密隔離**（[2026-12-05 掃描紀錄](./progress/2026-12-05-secrets-audit.md)）：補上 `.dockerignore`（目前 Dockerfile 的 `COPY . .` 可能夾帶本機 `.env`）、替換環境預設 DB 密碼、將 `.env` 權限由 `0644` 收緊。掃描本機 127 個 Git 提交未發現真實 API Key／私鑰；本機 `.env` 已填入金鑰且受 Git 忽略。

## ⚠️ 已知問題與注意事項 (Notes)
- PHP 8.5 的 `|>` 管道運算子為開發重點，整個 app/ 目錄目前尚無使用，`PiiMaskingService::mask()` 與 `ChatService::send()` 為最適合示範的切入點。
- `SecurityQaTest::fakeOpenAi()` 以 `str_contains($system, 'intent classifier')` 識別 IntentGuard，措辭一旦改變所有安全測試將無聲失敗——屬 technical debt。
- 第三方串接的 API Key 系統需預留設計空間。

## 📜 歷史進度
完整工作日誌見 [`progress/`](./progress/)。
