# Document Ingestion（Embedding Queue 化）設計

**日期：** 2026-06-23
**狀態：** 已確認，待實作

## 背景

`GenerateDocumentEmbeddingsJob` 已存在但從未被 dispatch——`RagEmbedCommand` 仍同步呼叫 `chunkAndEmbed()`，且沒有任何 HTTP API 可觸發文件入庫流程。本切片補上缺口：新增文件上傳 API，以 Queue Job 非同步執行切段 + Embedding 生成，並以 `embedding_status` 欄位追蹤狀態。

## 決策摘要

| 項目 | 決定 |
|------|------|
| 文件內容格式 | 純文字（`source` 欄位），非檔案上傳 |
| 狀態追蹤 | `documents.embedding_status`（`pending → processing → completed / failed`） |
| 邏輯封裝 | `StoreDocumentAction`（Controller 輕薄） |
| Pivot UUID | `DB::table('project_document')->insert()` + `Str::orderedUuid()` |

## 資料層

### `EmbeddingStatus` Enum

```php
// app/Enums/EmbeddingStatus.php
declare(strict_types=1);

namespace App\Enums;

enum EmbeddingStatus: string
{
    case Pending    = 'pending';
    case Processing = 'processing';
    case Completed  = 'completed';
    case Failed     = 'failed';
}
```

### Migration

`documents` 表新增欄位：
```sql
ALTER TABLE documents ADD COLUMN embedding_status TEXT NOT NULL DEFAULT 'pending';
```

### Document Model

```php
protected function casts(): array
{
    return [
        'metadata'         => 'array',
        'embedding_status' => EmbeddingStatus::class,
    ];
}
```

## API 層

### 路由

```
POST /api/projects/{project}/documents
```

加入現有 `project.context` middleware 群組。

### Request Body（JSON）

```json
{
    "title":    "產品說明",
    "source":   "這是文件內容...",
    "priority": 1
}
```

- `title`：required, string
- `source`：required, string
- `priority`：optional, integer, default `0`

### Response

`201 Created`：
```json
{
    "id":               "01926...",
    "title":            "產品說明",
    "embedding_status": "pending"
}
```

### StoreDocumentAction

```php
// app/Documents/StoreDocumentAction.php
final class StoreDocumentAction
{
    public function execute(Project $project, string $title, string $source, int $priority = 0): Document
    {
        $document = Document::create([
            'title'            => $title,
            'source'           => $source,
            'embedding_status' => EmbeddingStatus::Pending,
        ]);

        DB::table('project_document')->insert([
            'id'          => Str::orderedUuid()->toString(),
            'project_id'  => $project->id,
            'document_id' => $document->id,
            'priority'    => $priority,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        GenerateDocumentEmbeddingsJob::dispatch($document, $project);

        return $document;
    }
}
```

### DocumentController

```php
// app/Http/Controllers/DocumentController.php
final class DocumentController extends Controller
{
    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'title'    => ['required', 'string', 'max:255'],
            'source'   => ['required', 'string'],
            'priority' => ['integer'],
        ]);

        $document = (new StoreDocumentAction())->execute(
            $project,
            $validated['title'],
            $validated['source'],
            (int) ($validated['priority'] ?? 0),
        );

        return response()->json([
            'id'               => $document->id,
            'title'            => $document->title,
            'embedding_status' => $document->embedding_status->value,
        ], 201);
    }
}
```

## Job 更新

`GenerateDocumentEmbeddingsJob::handle()` 補上狀態轉換：

```php
public function handle(): void
{
    if ($this->project->openai_api_key === null) {
        $this->fail(new EmbeddingException("Project {$this->project->id} has no OpenAI API key."));
        return;
    }

    $this->document->update(['embedding_status' => EmbeddingStatus::Processing]);

    (new EmbeddingService($this->project))->chunkAndEmbed($this->document);

    $this->document->update(['embedding_status' => EmbeddingStatus::Completed]);
}

public function failed(\Throwable $e): void
{
    $this->document->update(['embedding_status' => EmbeddingStatus::Failed]);
}
```

## 測試策略

### `DocumentControllerTest`（Feature）

1. `test_store_creates_document_and_dispatches_job` — `Queue::fake()` 驗證 Job dispatch、201 response、`embedding_status = pending`
2. `test_store_requires_title_and_source` — 422 validation error
3. `test_store_attaches_document_to_project_with_priority` — DB 確認 `project_document` pivot 有正確 `priority`

### `GenerateDocumentEmbeddingsJobTest`（Feature）

1. `test_job_updates_status_to_processing_then_completed` — `Http::fake()` OpenAI embeddings，Job 執行後 status = `completed`
2. `test_job_sets_failed_status_on_openai_error` — OpenAI 500，`failed()` hook 後 status = `failed`
3. `test_job_fails_immediately_if_no_api_key` — project 無 key，`$this->fail()` 不重試

### `EmbeddingStatusTest`（Unit）

4 個 boundary 測試確認 enum values 正確（`pending`、`processing`、`completed`、`failed`）。

## 新增/修改檔案

| 動作 | 檔案 | 職責 |
|------|------|------|
| Create | `app/Enums/EmbeddingStatus.php` | 狀態 Enum |
| Create | `database/migrations/2026_06_23_000000_add_embedding_status_to_documents.php` | 新增欄位 |
| Modify | `app/Models/Document.php` | 新增 cast |
| Create | `app/Documents/StoreDocumentAction.php` | 建立文件 + attach + dispatch |
| Create | `app/Http/Controllers/DocumentController.php` | HTTP 入口 |
| Modify | `routes/api.php` | 新增路由 |
| Modify | `app/Jobs/GenerateDocumentEmbeddingsJob.php` | 補 status 轉換 + failed() hook |
| Create | `tests/Feature/DocumentControllerTest.php` | API 測試 |
| Create | `tests/Feature/GenerateDocumentEmbeddingsJobTest.php` | Job 測試 |
| Create | `tests/Unit/EmbeddingStatusTest.php` | Enum 測試 |

## 不在本切片範圍

- `GET /documents/{id}` 查詢 status 的 API（可在下一切片補上）
- 檔案上傳（multipart/form-data）
- `RagEmbedCommand` 改為 dispatch Job（可獨立 PR）
- Document 刪除 / 重新 embed
