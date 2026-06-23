# Document Ingestion Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 新增 `POST /api/projects/{project}/documents` API，以 Queue Job 非同步執行文件切段 + Embedding 生成，並以 `embedding_status` 欄位追蹤狀態。

**Architecture:** 新增 `EmbeddingStatus` Enum 與 migration；更新 `GenerateDocumentEmbeddingsJob` 補狀態轉換；新增 `StoreDocumentAction`（建文件 + attach pivot + dispatch）與 `DocumentController`。`GenerateDocumentEmbeddingsJob` 已存在但從未被 dispatch，本切片補上所有缺口。

**Tech Stack:** PHP 8.5 + Laravel 13 + PostgreSQL 18；PHPUnit + `Queue::fake()` + `Http::fake()`；`./vendor/bin/sail artisan test`（容器內）。

## Global Constraints

- `declare(strict_types=1);` 開頭所有 PHP 檔案
- 全面強制宣告參數與回傳型別，禁止使用 `mixed`
- Class → PascalCase；方法/變數 → camelCase
- PHP 8.5 Enum（backed enum: `string`），不用魔術字串
- `#[\NoDiscard]` 標註關鍵回傳值
- Pivot `project_document` 有 UUID PK，必須用 `DB::table('project_document')->insert()` + `Str::orderedUuid()->toString()`，不可用 `attach()`
- 測試用 `Tests\Concerns\RefreshDatabaseForOwner` trait
- Conventional Commits 格式（`feat(documents):`, `test(documents):` 等）
- YAGNI：不實作 GET status API、不做檔案上傳、不更新 `RagEmbedCommand`

---

## File Map

| 動作 | 檔案 | 職責 |
|------|------|------|
| Create | `app/Enums/EmbeddingStatus.php` | Pending/Processing/Completed/Failed 四態 |
| Create | `database/migrations/2026_06_23_000000_add_embedding_status_to_documents.php` | documents 表加欄位 |
| Modify | `app/Models/Document.php` | 新增 embedding_status cast |
| Modify | `app/Jobs/GenerateDocumentEmbeddingsJob.php` | 補 Processing→Completed + failed() hook |
| Create | `app/Documents/StoreDocumentAction.php` | 建文件 + attach pivot + dispatch |
| Create | `app/Http/Controllers/DocumentController.php` | HTTP 入口（store） |
| Modify | `routes/api.php` | 新增路由 |
| Create | `tests/Unit/EmbeddingStatusTest.php` | Enum values 測試 |
| Create | `tests/Feature/GenerateDocumentEmbeddingsJobTest.php` | Job 狀態轉換測試 |
| Create | `tests/Feature/DocumentControllerTest.php` | API 整合測試 |

---

## Task 1: EmbeddingStatus Enum + Migration + Document cast

**Files:**
- Create: `app/Enums/EmbeddingStatus.php`
- Create: `database/migrations/2026_06_23_000000_add_embedding_status_to_documents.php`
- Modify: `app/Models/Document.php`
- Test: `tests/Unit/EmbeddingStatusTest.php`

**Interfaces:**
- Produces: `EmbeddingStatus::Pending`, `EmbeddingStatus::Processing`, `EmbeddingStatus::Completed`, `EmbeddingStatus::Failed`（全大寫 case，value 為小寫字串）
- Produces: `Document::$embedding_status` 欄位，型別 `EmbeddingStatus`，可用 `$document->embedding_status->value` 取字串

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Unit/EmbeddingStatusTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\EmbeddingStatus;
use Tests\TestCase;

class EmbeddingStatusTest extends TestCase
{
    public function test_pending_value(): void
    {
        $this->assertSame('pending', EmbeddingStatus::Pending->value);
    }

    public function test_processing_value(): void
    {
        $this->assertSame('processing', EmbeddingStatus::Processing->value);
    }

    public function test_completed_value(): void
    {
        $this->assertSame('completed', EmbeddingStatus::Completed->value);
    }

    public function test_failed_value(): void
    {
        $this->assertSame('failed', EmbeddingStatus::Failed->value);
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
./vendor/bin/sail artisan test tests/Unit/EmbeddingStatusTest.php
```

預期：FAIL（`EmbeddingStatus` 不存在）

- [ ] **Step 3: 建立 EmbeddingStatus Enum**

建立 `app/Enums/EmbeddingStatus.php`：

```php
<?php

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

- [ ] **Step 4: 確認 Enum 測試通過**

```bash
./vendor/bin/sail artisan test tests/Unit/EmbeddingStatusTest.php
```

預期：4 tests, 4 passed

- [ ] **Step 5: 建立 Migration**

建立 `database/migrations/2026_06_23_000000_add_embedding_status_to_documents.php`：

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->text('embedding_status')->default('pending')->after('metadata');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropColumn('embedding_status');
        });
    }
};
```

執行 migration：

```bash
./vendor/bin/sail artisan migrate
```

- [ ] **Step 6: 更新 Document model**

`app/Models/Document.php` 現有 `casts()` 方法：

```php
// 原本
protected function casts(): array
{
    return ['metadata' => 'array'];
}
```

改為：

```php
use App\Enums\EmbeddingStatus;

// ...

protected $fillable = ['title', 'source', 'metadata', 'embedding_status'];

protected function casts(): array
{
    return [
        'metadata'         => 'array',
        'embedding_status' => EmbeddingStatus::class,
    ];
}
```

**注意**：`embedding_status` 也要加入 `$fillable`。

- [ ] **Step 7: 全套回歸**

```bash
./vendor/bin/sail artisan test
```

預期：原有 105 + 新增 4 = 109 tests 全數通過

- [ ] **Step 8: 提交**

```bash
git add app/Enums/EmbeddingStatus.php \
        database/migrations/2026_06_23_000000_add_embedding_status_to_documents.php \
        app/Models/Document.php \
        tests/Unit/EmbeddingStatusTest.php
git commit -m "feat(documents): EmbeddingStatus enum + documents.embedding_status 欄位"
```

---

## Task 2: GenerateDocumentEmbeddingsJob 補狀態轉換

**Files:**
- Modify: `app/Jobs/GenerateDocumentEmbeddingsJob.php`
- Create: `tests/Feature/GenerateDocumentEmbeddingsJobTest.php`

**Interfaces:**
- Consumes（Task 1）：`EmbeddingStatus::Processing`, `EmbeddingStatus::Completed`, `EmbeddingStatus::Failed`
- Consumes（既有）：`EmbeddingService::chunkAndEmbed(Document): void`
- 既有 Job 結構：`public int $tries = 3`；constructor `(Document $document, Project $project)`；`handle(): void` 呼叫 `chunkAndEmbed`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/GenerateDocumentEmbeddingsJobTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EmbeddingStatus;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class GenerateDocumentEmbeddingsJobTest extends TestCase
{
    use RefreshDatabaseForOwner;

    private function fakeEmbeddingResponse(): array
    {
        return [
            'data'  => [['embedding' => array_fill(0, 1536, 0.1)]],
            'usage' => ['prompt_tokens' => 5, 'total_tokens' => 5],
        ];
    }

    public function test_job_updates_status_to_processing_then_completed(): void
    {
        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create([
            'source'           => 'Hello world test content',
            'embedding_status' => EmbeddingStatus::Pending,
        ]);

        Http::fake([
            'https://api.openai.com/v1/embeddings' => Http::response($this->fakeEmbeddingResponse()),
        ]);

        (new GenerateDocumentEmbeddingsJob($document, $project))->handle();

        $document->refresh();
        $this->assertSame(EmbeddingStatus::Completed, $document->embedding_status);
    }

    public function test_job_sets_failed_status_on_openai_error(): void
    {
        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create([
            'source'           => 'Hello world test content',
            'embedding_status' => EmbeddingStatus::Pending,
        ]);

        Http::fake([
            'https://api.openai.com/v1/embeddings' => Http::response([], 500),
        ]);

        $job = new GenerateDocumentEmbeddingsJob($document, $project);

        try {
            $job->handle();
        } catch (\Throwable $e) {
            $job->failed($e);
        }

        $document->refresh();
        $this->assertSame(EmbeddingStatus::Failed, $document->embedding_status);
    }

    public function test_job_fails_immediately_if_no_api_key(): void
    {
        $project  = Project::factory()->create(['openai_api_key' => null]);
        $document = Document::factory()->create([
            'source'           => 'Hello world test content',
            'embedding_status' => EmbeddingStatus::Pending,
        ]);

        Http::fake();

        (new GenerateDocumentEmbeddingsJob($document, $project))->handle();

        Http::assertNothingSent();
        $document->refresh();
        // status 維持 pending（fail() 不走 failed() hook）
        $this->assertSame(EmbeddingStatus::Pending, $document->embedding_status);
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
./vendor/bin/sail artisan test tests/Feature/GenerateDocumentEmbeddingsJobTest.php
```

預期：3 FAIL（`failed()` method 不存在，狀態未更新）

- [ ] **Step 3: 更新 GenerateDocumentEmbeddingsJob**

完整替換 `app/Jobs/GenerateDocumentEmbeddingsJob.php`：

```php
<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\EmbeddingStatus;
use App\Exceptions\EmbeddingException;
use App\Models\Document;
use App\Models\Project;
use App\Rag\EmbeddingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateDocumentEmbeddingsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly Document $document,
        public readonly Project  $project,
    ) {}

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
}
```

- [ ] **Step 4: 確認 Job 測試通過**

```bash
./vendor/bin/sail artisan test tests/Feature/GenerateDocumentEmbeddingsJobTest.php
```

預期：3 tests, 3 passed

- [ ] **Step 5: 全套回歸**

```bash
./vendor/bin/sail artisan test
```

預期：109 + 3 = 112 tests 全數通過

- [ ] **Step 6: 提交**

```bash
git add app/Jobs/GenerateDocumentEmbeddingsJob.php \
        tests/Feature/GenerateDocumentEmbeddingsJobTest.php
git commit -m "feat(documents): GenerateDocumentEmbeddingsJob 補 status 轉換 + failed() hook"
```

---

## Task 3: StoreDocumentAction + DocumentController + Route

**Files:**
- Create: `app/Documents/StoreDocumentAction.php`
- Create: `app/Http/Controllers/DocumentController.php`
- Modify: `routes/api.php`
- Create: `tests/Feature/DocumentControllerTest.php`

**Interfaces:**
- Consumes（Task 1）：`EmbeddingStatus::Pending`
- Consumes（Task 2）：`GenerateDocumentEmbeddingsJob::dispatch(Document $document, Project $project): void`
- Produces：`POST /api/projects/{project}/documents` → `201 { id, title, embedding_status }`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/DocumentControllerTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EmbeddingStatus;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class DocumentControllerTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_store_creates_document_and_dispatches_job(): void
    {
        Queue::fake();

        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", [
            'title'  => '產品說明書',
            'source' => '這是產品說明文字內容。',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['id', 'title', 'embedding_status'])
            ->assertJsonFragment([
                'title'            => '產品說明書',
                'embedding_status' => 'pending',
            ]);

        $this->assertDatabaseHas('documents', [
            'title'            => '產品說明書',
            'embedding_status' => 'pending',
        ]);

        Queue::assertDispatched(GenerateDocumentEmbeddingsJob::class);
    }

    public function test_store_requires_title_and_source(): void
    {
        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'source']);
    }

    public function test_store_attaches_document_to_project_with_priority(): void
    {
        Queue::fake();

        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", [
            'title'    => '優先文件',
            'source'   => '高優先級內容',
            'priority' => 5,
        ]);

        $response->assertStatus(201);

        $documentId = $response->json('id');

        $pivot = DB::table('project_document')
            ->where('project_id', $project->id)
            ->where('document_id', $documentId)
            ->first();

        $this->assertNotNull($pivot);
        $this->assertSame(5, (int) $pivot->priority);
    }

    public function test_store_uses_default_priority_zero(): void
    {
        Queue::fake();

        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", [
            'title'  => '預設優先文件',
            'source' => '一般內容',
        ]);

        $response->assertStatus(201);

        $documentId = $response->json('id');

        $pivot = DB::table('project_document')
            ->where('project_id', $project->id)
            ->where('document_id', $documentId)
            ->first();

        $this->assertSame(0, (int) $pivot->priority);
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
./vendor/bin/sail artisan test tests/Feature/DocumentControllerTest.php
```

預期：4 FAIL（路由不存在，404）

- [ ] **Step 3: 建立 StoreDocumentAction**

建立 `app/Documents/StoreDocumentAction.php`：

```php
<?php

declare(strict_types=1);

namespace App\Documents;

use App\Enums\EmbeddingStatus;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StoreDocumentAction
{
    #[\NoDiscard]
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

- [ ] **Step 4: 建立 DocumentController**

建立 `app/Http/Controllers/DocumentController.php`：

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Documents\StoreDocumentAction;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DocumentController extends Controller
{
    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'title'    => ['required', 'string', 'max:255'],
            'source'   => ['required', 'string'],
            'priority' => ['sometimes', 'integer'],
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

- [ ] **Step 5: 新增路由**

`routes/api.php` 在現有 `project.context` group 內新增一行：

```php
// 現有：
Route::prefix('projects/{project}')
    ->middleware('project.context')
    ->group(function (): void {
        Route::post('conversations', [ChatController::class, 'createConversation']);
        Route::post('conversations/{conversation}/messages', [ChatController::class, 'sendMessage']);
        // 新增：
        Route::post('documents', [DocumentController::class, 'store']);
    });
```

並在 `routes/api.php` 頂端 `use` 區塊加入：

```php
use App\Http\Controllers\DocumentController;
```

- [ ] **Step 6: 確認 Controller 測試通過**

```bash
./vendor/bin/sail artisan test tests/Feature/DocumentControllerTest.php
```

預期：4 tests, 4 passed

- [ ] **Step 7: 全套回歸**

```bash
./vendor/bin/sail artisan test
```

預期：112 + 4 = 116 tests 全數通過

- [ ] **Step 8: 提交**

```bash
git add app/Documents/StoreDocumentAction.php \
        app/Http/Controllers/DocumentController.php \
        routes/api.php \
        tests/Feature/DocumentControllerTest.php
git commit -m "feat(documents): StoreDocumentAction + DocumentController POST /documents"
```
