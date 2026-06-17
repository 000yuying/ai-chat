# 0002 — RAG 多租戶隔離與權重優先級檢索

- **狀態**：Accepted
- **相關**：[0003 三層安全](./0003-three-layer-security.md)、[`docs/specs/03_RAG_Implementation.md`](../specs/03_RAG_Implementation.md)

## 背景 (Context)

本框架的核心願景是「平台與專案分離」：同一套底盤承載多個業務專案（旅遊助手、健康顧問等）。各專案的知識文件絕不可互相洩漏，否則造成嚴重的資料外洩與信任問題。同時，同一專案內不同文件的權威性不同，檢索應能反映優先級。

## 決策 (Decision)

1. **多租戶隔離**：所有向量檢索強制帶入 `project_id`，於資料庫層以 PostgreSQL Row-Level Security (RLS) 強制隔離，杜絕跨租戶檢索。
2. **權重優先級檢索**：文件附帶權重，檢索時將相似度與權重結合排序，使高權威文件優先進入上下文。

## 取捨與後果 (Consequences)

- ✅ 隔離由資料庫層（RLS）保證，即使應用層漏帶條件也不會洩漏。
- ✅ 權重機制讓業務方可調控知識優先級，無需改程式。
- ⚠️ RLS 與 pgvector 的查詢計畫需調校，避免隔離條件破壞 HNSW 索引效益。
- ⚠️ 權重與相似度的加權公式需可配置並持續校準（見 [0004](./0004-tiered-reply-by-similarity.md)）。