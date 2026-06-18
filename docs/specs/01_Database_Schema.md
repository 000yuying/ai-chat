# 資料庫架構設計 (Database Schema)

## 1. 核心設計原則
*   **ID 類型:** 全面採用 `UUIDv7` (PostgreSQL 18 原生支援)。
*   **多租戶隔離:** PostgreSQL Row-Level Security（RLS，DB 層強制，app 以非-superuser 角色連線）+ Eloquent global scope（應用層），詳見 ADR 0002。

---

## 2. 核心表結構

### `projects` (專案配置)
儲存個別 AI 專案（旅遊、健康等）的憲法、拒絕語氣與安全配置。

### `documents` & `document_chunks` (RAG 知識庫)
*   支援多個專案共享同一份文件。
*   使用 `vector(1536)` 存儲 Embedding 並建立 HNSW 索引。
*   **隔離**：`documents`/`document_chunks` 為共享資源（無 `project_id`），租戶隔離經 `project_document` pivot 的 RLS EXISTS 子查詢；`project_document` 本身以 `project_id` RLS 隔離（詳見 ADR 0002 與 RAG 知識庫切片）。

### `project_document` (多對多權限)
*   包含 `priority` 欄位，定義文件在特定專案中的權重（專案專屬資料 > 通用資料）。

### `conversations` & `messages` (對話紀錄)
*   `conversations` 儲存 `context_summary` (對話摘要)。
*   `messages` 記錄 `max_retrieval_score` (檢索信心分數) 與 `usage` (Token 計費)。

---

## 3. 全局配置 (Global Settings)
*   `global_redlines`: 存儲於 Redis 中的正則表達式列表，用於 Middleware 立即攔截。
