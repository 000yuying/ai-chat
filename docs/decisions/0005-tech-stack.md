# 0005 — 技術棧選型：Laravel 13 + PHP 8.5 + PostgreSQL 18

- **狀態**：Accepted
- **相關**：[0001 UUIDv7](./0001-use-uuidv7.md)、[`docs/specs/00_Architecture_Overview.md`](../specs/00_Architecture_Overview.md)

## 背景 (Context)

需為通用 AI 對話框架選定後端技術棧，要求：強型別與可維護性、原生 UUIDv7 與非同步 I/O、以及單一資料庫即可承載向量檢索（避免額外引入向量資料庫的運維成本）。

## 決策 (Decision)

- **Backend：Laravel 13** — 成熟生態、原生 UUIDv7 與 Async I/O、Queue 機制適合非同步 Embedding 生成。
- **Runtime：PHP 8.5** — 強型別、Enum、Pipe Operator `|>` 與 `#[NoDiscard]` 提升串流邏輯可讀性與安全性。
- **Database：PostgreSQL 18** — pgvector HNSW 索引提供高效向量檢索，RLS 支援多租戶隔離（見 [0002](./0002-multi-tenant-rag-isolation.md)），單一資料庫同時承載關聯與向量資料。

## 取捨與後果 (Consequences)

- ✅ 單一資料庫承載關聯 + 向量，降低運維複雜度。
- ✅ PHP 8.5 強型別與 Laravel 慣例支撐多人協作的一致性。
- ⚠️ 採用較新版本（Laravel 13 / PHP 8.5 / PG 18），須留意生態套件相容性與升級節奏。
- ⚠️ **現況落差**：目前 repo 實作為 Node.js/TypeScript MCP 伺服器（`src/`），本決策描述的是目標框架的願景棧；兩者並存期間須在 `MEMORY.md` 明確區分。