# 2026-06-17 — 租戶 + 對話核心切片實作

- **執行者**：Claude（subagent-driven,每 task 實作+審查+最終 opus 整分支審查）
- **分支**：`feat/db-tenant-chat`
- **對應**：[spec](../../specs/implementation/2026-06-17-db-tenant-chat.md)、[plan](../../specs/implementation/2026-06-17-db-tenant-chat-plan.md)

## 完成事項（5 task，9 commit）
1. 雙連線 + 非-superuser `app_user` 角色 + 測試 harness（`RefreshDatabaseForOwner`）(`5d2b751`,fix `b573c88`)
2. `projects` 表 + Project model（UUIDv7,無 RLS）(`a266a5c`)
3. `MessageRole` enum + `ProjectContext` 服務（singleton）(`457ada4`)
4. `conversations`/`messages` 表 + RLS policy（NULLIF 守、WITH CHECK）+ 原生 SQL DB 層隔離測試 (`3d20038`)
5. `BelongsToProject` trait + Conversation/Message models + factories + Eloquent 隔離/cast 測試 + 修正 01_Database_Schema (`c2a17c9`)
6. 最終審查修正：spec 去 FORCE 對齊、FK 索引、ProjectContext UUID 驗證、strict_types (`8844578`)

## 關鍵決策與發現
- **RLS 須非-superuser 才生效**：superuser 繞過 RLS,故 runtime 用 `app_user`（非-superuser）連線、migration 走 `pgsql_owner`（sail）。`TenantRoleTest` 斷言 `usesuper=false` 把關。
- **UUIDv7**：此 Laravel 13.16 無 `HasVersion7Uuids`,但 `HasUuids::newUniqueId()` 已回 `Str::uuid7()`（真 v7）→ models 用 `HasUuids`。
- **RLS policy** 用 `NULLIF(current_setting('app.current_project_id', true), '')::uuid`：未設定(NULL)與 `forget()`(空字串)都成 NULL → 安全預設看不到列,且避免 `''::uuid` 型別錯誤。`WITH CHECK` 防跨租戶寫入。
- FK 鏈式 `->index()` 在 PG driver 撞重複約束名 → 改用顯式命名索引。

## 驗收結果
- 全套 **16/16 測試綠**（HealthCheck、TenantRole、Project、ProjectContext、RlsIsolation、EloquentTenancy）；pint clean；phpstan 0 errors。
- 原生 SQL 測試證明 DB 層 RLS 真實隔離（插 A+B 兩列,context=B 只見 1 列）。
- opus 最終整分支審查：RLS 隔離為真、無洩漏路徑,findings 已修。

## 下一步
- **RAG 知識庫切片**：documents / document_chunks（vector(1536)+HNSW）/ project_document（priority），沿用 RLS + BelongsToProject 模式。
