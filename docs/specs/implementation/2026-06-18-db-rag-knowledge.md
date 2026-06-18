# 實作切片設計：RAG 知識庫資料層 (RAG Knowledge Data)

- **日期**：2026-06-18
- **狀態**：Approved（待實作）
- **類型**：實作切片設計（第三個切片）
- **相關**：[ADR 0001 UUIDv7](../../decisions/0001-use-uuidv7.md)、[ADR 0002 多租戶隔離+權重](../../decisions/0002-multi-tenant-rag-isolation.md)、[ADR 0005 技術棧](../../decisions/0005-tech-stack.md)、[01 資料庫設計](../01_Database_Schema.md)、[租戶+對話核心切片](./2026-06-17-db-tenant-chat.md)

## 背景 (Context)

延續租戶+對話核心切片的多租戶模式，建立 RAG 知識庫的**資料層**：共享文件（`documents`）、分塊與向量（`document_chunks`）、與專案↔文件的權重授權（`project_document`）。向量相似度搜尋、chunking、embedding 生成、文件匯入 pipeline、三段式回覆等屬 **RAG 引擎切片**，不在此。

## 前置決策 (Decisions)

| # | 決策 | 理由 |
|---|------|------|
| 1 | `documents`/`document_chunks` **共享**（無 `project_id`）；授權經 `project_document` pivot | [01_Schema](../01_Database_Schema.md)「支援多專案共享同一份文件」+ ADR 0002 權重（專案專屬>通用） |
| 2 | 隔離：`project_document` 直接 `project_id` RLS（USING+WITH CHECK）；`documents`/`chunks` 經 pivot **EXISTS 子查詢**（USING-only） | 共享文件無單一 project_id，須用 pivot 判斷授權 |
| 3 | documents/chunks RLS = `USING (EXISTS pivot)`（讀隔離）+ `WITH CHECK (true)`；project_document 直接 project_id（USING+WITH CHECK） | PG 中省略 WITH CHECK 會把 USING 當成 INSERT 檢查→「文件未連結前無法插入」死結；`WITH CHECK (true)` 解之。讀隔離不減，且租戶建的文件須經 project-scoped pivot 連到自己專案才可見→無法跨租戶注入/讀取 |
| 4 | embedding = **`vector(1536)`** + HNSW（`vector_cosine_ops`）；維度 = `config('rag.embedding_dimensions', 1536)` | 依 01_Schema；OpenAI 系列通用維度；常數化便於日後調整 |
| 5 | 向量讀寫/相似度搜尋、chunking、embedding 生成 **延到 RAG 引擎切片**；本切片只建結構與索引 | YAGNI；資料層與檢索引擎分離 |
| 6 | 框架維持**多租戶能力**（單租戶=N=1，多租戶=多筆 project），兩種部署皆支援 → 新增 **ADR 0006** | 確立架構立場，避免未來模糊 |

## 範圍 (Scope)

### 資料表（全 UUIDv7 主鍵 + `created_at`/`updated_at`）

**`documents`**（共享文件；無 `project_id`）

| 欄位 | 型別 | 說明 |
|---|---|---|
| `id` | uuid (v7) | PK |
| `title` | string | 文件標題 |
| `source` | string, nullable | 來源（路徑/URL） |
| `metadata` | jsonb, default `{}` | 預留 |

**`document_chunks`**（分塊 + 向量；無 `project_id`，隔離靠 pivot）

| 欄位 | 型別 | 說明 |
|---|---|---|
| `id` | uuid (v7) | PK |
| `document_id` | uuid, FK→documents, indexed, cascade | |
| `chunk_index` | integer | 文件內順序 |
| `content` | text | 分塊文字 |
| `embedding` | `vector(1536)` | 向量（raw SQL 建欄 + HNSW 索引） |
| `metadata` | jsonb, nullable | |

**`project_document`**（pivot；project-scoped）

| 欄位 | 型別 | 說明 |
|---|---|---|
| `id` | uuid (v7) | PK |
| `project_id` | uuid, FK→projects, indexed, cascade | |
| `document_id` | uuid, FK→documents, indexed, cascade | |
| `priority` | integer, default 0 | 權重（專案專屬>通用，ADR 0002） |
| | unique(`project_id`, `document_id`) | 同一專案不重複連結同一文件 |

### 組件 A：config

- `config/rag.php`：`return ['embedding_dimensions' => (int) env('RAG_EMBEDDING_DIMENSIONS', 1536)];`
- `.env.example` 加 `RAG_EMBEDDING_DIMENSIONS=1536`。

### 組件 B：Migrations

- 時間戳前綴晚於既有 messages（`0001_01_01_000005`）與其 RLS（`...000006`）。
- `documents`、`project_document` 用 Schema builder。
- `document_chunks`：Schema builder 建非向量欄；`embedding` 欄與 HNSW 索引用 `DB::statement` raw SQL（Laravel Blueprint 無 `vector` 型別）：
  ```sql
  ALTER TABLE document_chunks ADD COLUMN embedding vector(1536);
  CREATE INDEX document_chunks_embedding_hnsw
    ON document_chunks USING hnsw (embedding vector_cosine_ops);
  ```
  維度由 `config('rag.embedding_dimensions')` 內插（整數，安全）。
- RLS migration（在三表建立後）：
  ```sql
  -- project_document：直接 project-scoped
  ALTER TABLE project_document ENABLE ROW LEVEL SECURITY;
  CREATE POLICY tenant_isolation ON project_document
    USING (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid)
    WITH CHECK (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid);

  -- documents / document_chunks：經 pivot EXISTS 讀隔離 + WITH CHECK(true)
  ALTER TABLE documents ENABLE ROW LEVEL SECURITY;
  CREATE POLICY tenant_isolation ON documents
    USING (EXISTS (SELECT 1 FROM project_document pd
      WHERE pd.document_id = documents.id
        AND pd.project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid))
    WITH CHECK (true);

  ALTER TABLE document_chunks ENABLE ROW LEVEL SECURITY;
  CREATE POLICY tenant_isolation ON document_chunks
    USING (EXISTS (SELECT 1 FROM project_document pd
      WHERE pd.document_id = document_chunks.document_id
        AND pd.project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid))
    WITH CHECK (true);
  ```
  > `WITH CHECK (true)` 是關鍵：PG 省略 WITH CHECK 時會把 USING 當 INSERT 檢查，造成「文件未連結前無法插入」死結。讀隔離由 USING(EXISTS pivot) 保證；寫入開放但因 pivot 為 project-scoped，租戶無法把文件連到他人專案 → 不破讀隔離。不用 FORCE（owner 匯入/seed 須繞過；app_user 為非-owner，RLS 自動套用）。

### 組件 C：Models

- `App\Models\Document`（`HasUuids`；`metadata`→array cast；`chunks()` hasMany；`projects()` belongsToMany(Project, 'project_document') `->withPivot('priority')->withTimestamps()`）。
- `App\Models\DocumentChunk`（`HasUuids`；`metadata`→array cast；`document()` belongsTo）。**不**用 BelongsToProject（無 project_id；隔離靠 RLS）。embedding 不在本切片 cast。
- `project_document` 以 pivot 形式存取；若需模型則 `App\Models\ProjectDocument`（`HasUuids` + `BelongsToProject`，有 project_id）。
- Factories：`DocumentFactory`、`DocumentChunkFactory`（embedding 留空/不設）。

### 測試（TDD，`tests/Feature`）

> 設定資料用 **owner 連線**（`DB::connection('pgsql_owner')`）插入 documents/chunks/pivot（繞過 RLS 模擬匯入）；查詢用預設（app_user）驗 RLS。

1. **chunks RLS 隔離**：D1 連 A、D2 連 B；context=A 下 app_user 查 `document_chunks` 只見 D1 的 chunks；切 B 只見 D2；無 context → 零列。
2. **documents RLS 隔離**：context=A 只見連結到 A 的文件。
3. **project_document scope**：context=A 只見/只能寫 A 的連結（USING+WITH CHECK）。
4. **belongsToMany + priority**：`$document->projects` 帶 `pivot->priority`；`$project->documents` 反向可用。
5. **cascade**：刪 document → chunks 與 pivot 連帶刪。

## 驗收條件 (Acceptance)

1. `migrate:fresh` 成功，三表 + `vector(1536)` 欄 + HNSW 索引 + RLS policies 建立。
2. chunks/documents RLS 隔離測試通過（跨專案在 DB 層不可見）。
3. project_document project_id RLS 測試通過。
4. belongsToMany priority pivot 測試通過。
5. `sail artisan test` 全綠；`pint --test`、`phpstan analyse` clean。

## 不在範圍 (Out of Scope)

- ❌ 向量相似度搜尋 / HNSW 查詢 / chunking / embedding 生成 / 文件匯入 pipeline（RAG 引擎切片）。
- ❌ pgvector-php cast 套件與 embedding 的 Eloquent 讀寫（引擎切片）。
- ❌ 三段式回覆、Prompt 組裝、權重排序邏輯（引擎切片；本切片僅存 priority 欄）。
- ❌ 安全層（global_redlines）、Chat API。

## 風險與注意 (Risks)

- **HNSW 建索引成本**：空表建 HNSW 索引成本低；大量資料時 build 較慢，但屬匯入/維運考量，非本切片。
- **embedding 維度鎖定**：`vector(1536)` 在建表時固定；改維度需 migration。維度集中於 `config/rag.php`，但 pgvector 欄位無法動態變更，須留意。
- **documents/chunks 寫入治理（WITH CHECK true）**：app_user 可寫入共享 KB（`WITH CHECK (true)`），但這不破讀隔離（須經 project-scoped pivot 連到自己專案才可見，無法跨租戶注入）。「runtime 不應寫共享 KB」屬寫入治理，留待匯入 pipeline 切片以流程/權限收斂（可考慮對 app_user 收回 documents/chunks 的 INSERT/UPDATE/DELETE）。
- **EXISTS 子查詢效能**：RLS 每次讀都跑 pivot EXISTS;`project_document(project_id, document_id)` 已 indexed,單查成本低;大規模檢索效能於引擎切片以查詢計畫驗證。
