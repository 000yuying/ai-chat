# 0006 — 框架維持多租戶能力（單/多租戶部署皆支援）

- **狀態**：Accepted
- **相關**：[0002 多租戶隔離](./0002-multi-tenant-rag-isolation.md)、[租戶+對話核心切片](../specs/implementation/2026-06-17-db-tenant-chat.md)

## 背景 (Context)

本專案定位為可被多個產品沿用的「AI 對話核心框架」。出現一個問題：框架被多產品復用時，資料該「單一共享 DB 多租戶」還是「每產品各自 DB」？兩者影響是否需要 DB 層 RLS 與共享知識模型。

## 決策 (Decision)

框架**內建多租戶能力**（`projects` 表 + PostgreSQL RLS 經非-superuser 角色 + Eloquent scope），且**同時支援兩種部署形態**：

- **多租戶部署**：一套部署服務多個業務專案（多筆 `projects`），RLS 跨租戶隔離，知識庫可經 `project_document` 共享通用文件。
- **單租戶部署**：一個產品一次部署，視為 `projects` 僅一筆（N=1），多租戶機制不礙事。

## 取捨與後果 (Consequences)

- ✅ 不確定未來部署形態時的低後悔選擇：多→單只是「不用」，單→多則需痛苦回頭補 RLS/`project_id`/改查詢。
- ✅ 符合「平台與專案分離」願景與 ADR 0002。
- ⚠️ 單租戶部署會攜帶用不到的 RLS 機制（成本極低：建一筆 project、設定一次情境）。
- ⚠️ RLS 須以非-superuser 角色連線才生效（已於租戶+對話核心切片落實）。
