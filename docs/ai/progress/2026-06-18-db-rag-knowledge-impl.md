# 2026-06-18 — RAG 知識庫資料層切片實作

- **執行者**：Claude（subagent-driven，每 task 實作+審查+最終 opus 整分支審查）
- **分支**：`feat/db-rag-knowledge`
- **對應**：[spec](../../specs/implementation/2026-06-18-db-rag-knowledge.md)、[plan](../../specs/implementation/2026-06-18-db-rag-knowledge-plan.md)

## 完成事項（5 task，9 commit）
1. `config/rag.php` + `documents` 表 + Document model (`a29138f`)
2. `document_chunks` 表（`vector(1536)` + HNSW raw SQL）+ DocumentChunk model (`7ac1cd3`)；強化 catalog 斷言 (`97ba4b3`)
3. `project_document` pivot + ProjectDocument model + belongsToMany priority (`7063541`)
4. 三表 RLS（documents/chunks `USING EXISTS`+`WITH CHECK true`、project_document `project_id`）+ 隔離/cascade 測試 (`bb7643f`)；設計修正 (`ea53ef0`)
5. ADR 0006（框架多租戶能力）+ 01_Schema 補註 + migration 註解修正 (`5733ea7`)

## 關鍵決策與發現
- **共享文件隔離**：documents/chunks 無 project_id（共享），租戶隔離經 `project_document` pivot 的 RLS EXISTS 子查詢。
- **`WITH CHECK (true)` 的必要性**：PostgreSQL 中 policy 省略 WITH CHECK 會把 USING 當成 INSERT 檢查 → 「文件未連結前無法插入」死結。改 `WITH CHECK (true)` 解之;讀隔離由 USING(EXISTS pivot) 保證,租戶無法跨租戶注入(pivot 為 project-scoped)。
- **跨連線可見性**：RefreshDatabase 下兩連線是不同交易,owner-seed app_user 讀不到。故 RLS 隔離測試全程 app_user 單連線情境切換;`RefreshDatabaseForOwner` 加 `pgsql_owner` 至 connectionsToTransact 以 rollback owner 寫入。
- embedding 維度常數化 `config('rag.embedding_dimensions', 1536)`;embedding 欄 nullable（生成屬引擎切片）。

## 驗收結果
- 全套 **27/27 測試綠**;pint clean;phpstan 0 errors。
- 隔離測試證 DB 層 RLS（插 A+B 兩列、各情境只見 1 列);catalog 斷言驗 `udt_name=vector` + `indexdef hnsw`。
- opus 最終審查：READY TO MERGE，無跨租戶洩漏路徑（含巢狀 RLS 子查詢驗證）。

## 下一步
- **RAG 引擎切片**：向量搜尋（HNSW cosine）、chunking、embedding 生成（非同步）、priority 權重排序、pgvector Eloquent cast。
