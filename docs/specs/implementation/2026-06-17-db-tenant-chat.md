# 實作切片設計：租戶 + 對話核心 (Tenant + Chat Core)

- **日期**：2026-06-17
- **狀態**：Approved（待實作）
- **類型**：實作切片設計（第二個切片）
- **相關**：[ADR 0001 UUIDv7](../../decisions/0001-use-uuidv7.md)、[ADR 0002 多租戶隔離](../../decisions/0002-multi-tenant-rag-isolation.md)、[01 資料庫設計](../01_Database_Schema.md)、[環境地基切片](./2026-06-17-env-foundation.md)

## 背景 (Context)

環境地基完成後，建立核心資料模型的第一層：租戶根（`projects`）與對話資料（`conversations`、`messages`），並在這些表上確立**多租戶隔離模式**。RAG 知識庫（documents/chunks/pivot + pgvector）為獨立的下一切片。

## 前置決策 (Decisions)

| # | 決策 | 理由 |
|---|------|------|
| 1 | 隔離採 **RLS + Eloquent global scope** 雙層 | honor [ADR 0002](../../decisions/0002-multi-tenant-rag-isolation.md)；DB 層強制 + 應用層便利，縱深防禦 |
| 2 | 本切片表：**projects + conversations + messages** | RAG 表（pgvector）拆下一切片，避免一次吞太多 |
| 3 | `projects` **不套 RLS**；RLS 只套 `conversations`、`messages` | projects 是租戶登錄/設定表，由管理面存取；scoped 資料才需租戶隔離 |
| 4 | `external_user_id` 為 nullable string，**暫不關聯 users 表** | YAGNI；端使用者模型待業務需求明確 |
| 5 | `role` 用 PHP backed Enum `user`/`assistant`/`system` | 對齊 `00_core_mandates` 禁用魔術字串 |
| 6 | 修正 `01_Database_Schema.md`「邏輯隔離」字樣 → 與 ADR 0002 對齊 | 消除文件與 ADR 衝突 |

## 範圍 (Scope)

### 資料表（全 UUIDv7 主鍵 + `created_at`/`updated_at`）

**`projects`**（租戶根 / 設定）

| 欄位 | 型別 | 說明 |
|---|---|---|
| `id` | uuid (v7) | PK |
| `name` | string | 專案名稱 |
| `slug` | string, unique | 識別用 |
| `constitution` | text | 憲法提示詞 |
| `rejection_tone` | text | 拒絕語氣 |
| `settings` | jsonb, default `{}` | 安全/其他配置（預留） |
| `is_active` | boolean, default true | |

**`conversations`**（對話）

| 欄位 | 型別 | 說明 |
|---|---|---|
| `id` | uuid (v7) | PK |
| `project_id` | uuid, FK→projects, indexed, on delete cascade | RLS 鍵 |
| `external_user_id` | string, nullable, indexed | 業務端使用者識別（不關聯 users） |
| `context_summary` | text, nullable | 對話摘要 |

**`messages`**（訊息）

| 欄位 | 型別 | 說明 |
|---|---|---|
| `id` | uuid (v7) | PK |
| `conversation_id` | uuid, FK→conversations, indexed, on delete cascade | |
| `project_id` | uuid, FK→projects, indexed | 反正規化供 RLS |
| `role` | string（Enum `MessageRole`） | user/assistant/system |
| `content` | text | |
| `max_retrieval_score` | float（real）, nullable | 檢索信心分數 |
| `usage` | jsonb, nullable | Token 計費 `{prompt_tokens, completion_tokens, total_tokens}` |

### 組件 A：Migrations

- 一張 migration 建 `projects`，一張建 `conversations`，一張建 `messages`（時間戳前綴須晚於 `0000_00_00_000000_enable_pgvector_extension`，早於未來 RAG 表）。
- 一張 migration 對 `conversations`、`messages` 啟用 RLS 並建立 policy：

```sql
ALTER TABLE conversations ENABLE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON conversations
  USING (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid)
  WITH CHECK (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid);
-- messages 同
```

> 不用 `FORCE ROW LEVEL SECURITY`：owner（`sail`，僅用於 migration/seed）需繞過 RLS；runtime 的 `app_user` 為非-owner，RLS 自動套用。`NULLIF(...,'')` 讓未設定（NULL）與 `forget()`（空字串）都成 NULL → 安全預設看不到列。`WITH CHECK` 同時防止 INSERT/UPDATE 跨租戶寫入。

### 組件 B：租戶情境（ProjectContext）

- `App\Tenancy\ProjectContext` 服務：`setProject(Project|string $project): void`，對當前 DB 連線執行 `SET app.current_project_id = '<uuid>'`；`forget()` 清除（`SET app.current_project_id = ''`）。
- 完整的「從 HTTP 請求解析當前專案」屬 API 切片；本切片只提供可程式化設定的機制（供服務與測試使用）。

### 組件 C：Eloquent 便利層

- `App\Models\Concerns\BelongsToProject` trait：
  - 全域 scope 自動加 `where project_id = <current context>`（context 未設定時不加，交由 RLS 兜底）。
  - `creating` 事件自動填入 `project_id`（若未指定且 context 已設）。
  - `project()` belongsTo 關聯。
- 套用於 `Conversation`、`Message`。

### 組件 D：Models

- `Project`（含 `settings` array cast、`is_active` bool cast、`conversations()` hasMany）。
- `Conversation`（用 `BelongsToProject`、`messages()` hasMany、factory）。
- `Message`（用 `BelongsToProject`、`role`→`MessageRole` enum cast、`usage`→array cast、`conversation()` belongsTo、factory）。
- `App\Enums\MessageRole`：backed enum `User`/`Assistant`/`System`。
- Factories：`ProjectFactory`、`ConversationFactory`、`MessageFactory`。

### 測試（TDD，`tests/Feature`）

1. **RLS DB 層強制**：以原生 SQL（繞過 Eloquent）設 `app.current_project_id` = A，插入；切到 B，`SELECT * FROM messages` 只見 B 的列 → 證明 DB 層隔離。
2. **Eloquent global scope**：A context 下 `Message::all()` / `Conversation::all()` 只回 A 的。
3. **建立自動填 project_id**：context=A 下 `Message::create([...])` 不指定 project_id，落地後 project_id=A。
4. **跨租戶讀取被擋**：context=A 無法讀到 B 的 conversation。
5. **Cast**：`role` 取回為 `MessageRole` enum；`usage` 取回為 array。
6. **`projects` 無 RLS**：可正常列出所有專案（不受 context 影響）。

## 驗收條件 (Acceptance)

1. `sail artisan migrate:fresh` 成功，三表 + RLS policy 建立。
2. RLS 隔離測試（原生 SQL）通過 —— 跨租戶資料在 DB 層不可見。
3. Eloquent global scope + 自動填 project_id 測試通過。
4. `sail artisan test` 全綠；`pint --test`、`phpstan analyse` clean。

## 不在範圍 (Out of Scope)

- ❌ `documents` / `document_chunks` / `project_document` / pgvector 欄位與 HNSW（下一切片）。
- ❌ 從 HTTP 請求解析專案、API 認證與 middleware 串接（API 切片）。
- ❌ `global_redlines`（Redis，安全層切片）。
- ❌ Token 計費的實際寫入邏輯（僅建欄位；寫入邏輯屬 Chat API 切片）。

## 風險與注意 (Risks)

- **RLS 與測試交易**：Laravel 測試常用 `RefreshDatabase`（交易包裹）。`SET app.current_project_id` 是 session 級設定，在交易內有效；確認測試中設定/清除情境正確，避免狀態洩漏到後續測試（每測試前重設）。
- **連線池/persistent 連線**：`SET` 黏在連線上；若用持久連線，請求結束須 `forget()`，避免情境殘留。本切片以服務方法明確設定/清除，API 切片再以 middleware 包裹「設定→處理→清除」。
- **UUIDv7 產生**：注意 Laravel 的 `HasUuids` trait 預設產生 **ordered UUIDv4**，非 v7。ADR 0001 要求 v7，須用 Laravel 的 `HasVersion7Uuids` trait（Laravel 11+ 提供）；實作時確認該 trait 在 Laravel 13 的正確名稱並驗證產出為 v7。
