# RAG 知識庫資料層 (RAG Knowledge Data) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 建立 `documents`/`document_chunks`(vector(1536)+HNSW)/`project_document`(priority) 三表與共享文件的多租戶 RLS（經 pivot 授權），不含向量檢索/embedding 生成。

**Architecture:** 共享 `documents`/`document_chunks`（無 project_id），授權經 `project_document` pivot（project-scoped）。RLS：`project_document` 直接比對 `project_id`（USING+WITH CHECK）；`documents`/`document_chunks` 經 pivot EXISTS 子查詢（USING-only，匯入走 owner 繞過）。runtime 以 app_user 連線經 RLS 唯讀過濾。

**Tech Stack:** Laravel 13、PHP 8.5（Sail）、PostgreSQL 18 + pgvector、PHPUnit 12、Larastan、Pint。

## Global Constraints

- 所有 PHP/artisan/composer 指令透過 `./vendor/bin/sail`（容器 = PHP 8.5）。
- 每個 PHP 檔開頭 `declare(strict_types=1);`。
- 主鍵一律 **UUIDv7**：用 `Illuminate\Database\Eloquent\Concerns\HasUuids`（此 Laravel 安裝的 `HasUuids::newUniqueId()` 回 `Str::uuid7()`，為真 v7；**無** `HasVersion7Uuids`）。
- migrations 以 owner 連線執行（測試用 `Tests\Concerns\RefreshDatabaseForOwner`，已存在）；runtime/測試查詢以預設 `pgsql`（app_user，非-superuser → RLS 生效）。
- RLS policy 用 `NULLIF(current_setting('app.current_project_id', true), '')::uuid` 守空值。
- **embedding 維度** = `config('rag.embedding_dimensions', 1536)`；`vector(1536)` + HNSW `vector_cosine_ops`。embedding 欄 nullable（生成屬引擎切片）。
- FK 索引用**顯式命名** `$table->index('col', 'name')`（鏈式 `->index()` 在 PG driver 會撞重複約束名）。
- **forward-compat**：Task 4 才加 RLS；Task 1-3 的測試讀取一律走 owner 連線（`DB::connection('pgsql_owner')` / `Model::on('pgsql_owner')`）或斷言 in-memory，確保加 RLS 後仍通過。
- Conventional Commits + `Co-Authored-By`。工作分支 `feat/db-rag-knowledge`（已建立）。

---

### Task 1: config/rag.php + documents 表 + Document model

**Files:**
- Create: `config/rag.php`、`database/migrations/0001_01_01_000007_create_documents_table.php`、`app/Models/Document.php`、`database/factories/DocumentFactory.php`
- Modify: `.env.example`
- Test: `tests/Feature/DocumentTest.php`

**Interfaces:**
- Consumes: 既有環境。
- Produces: `App\Models\Document`（`id` uuid v7、`title`、`source` nullable、`metadata` array；`chunks()` hasMany、`projects()` belongsToMany —— 關聯目標於後續 task 建立，關聯方法型別在呼叫時解析，不影響本 task）；`config('rag.embedding_dimensions')`。

- [ ] **Step 1: 寫失敗測試**

Create `tests/Feature/DocumentTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_document_created_with_uuid_v7_and_metadata_cast(): void
    {
        $doc = Document::factory()->create([
            'title' => 'Handbook',
            'metadata' => ['lang' => 'zh-TW'],
        ]);

        $this->assertSame('7', $doc->id[14]); // UUIDv7 版本碼
        $this->assertIsArray($doc->metadata);
        $this->assertSame('zh-TW', $doc->metadata['lang']);
        $this->assertNull($doc->source);
    }

    public function test_embedding_dimensions_config_default(): void
    {
        $this->assertSame(1536, config('rag.embedding_dimensions'));
    }
}
```
> 斷言用 `create()` 回傳的 in-memory 模型，不重讀 DB → 不受 Task 4 RLS 影響。

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=DocumentTest`
Expected: FAIL（`config/rag.php` / `App\Models\Document` 不存在）

- [ ] **Step 3: 建 config/rag.php**

Create `config/rag.php`：
```php
<?php

declare(strict_types=1);

return [
    'embedding_dimensions' => (int) env('RAG_EMBEDDING_DIMENSIONS', 1536),
];
```

- [ ] **Step 4: .env.example 加維度設定**

在 `.env.example` 的 AI/RAG 區塊加入：
```dotenv
RAG_EMBEDDING_DIMENSIONS=1536
```

- [ ] **Step 5: 建 documents migration**

Create `database/migrations/0001_01_01_000007_create_documents_table.php`：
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
        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('source')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
```

- [ ] **Step 6: 建 Document model**

Create `app/Models/Document.php`：
```php
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['title', 'source', 'metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_document')
            ->withPivot('priority')
            ->withTimestamps();
    }
}
```

- [ ] **Step 7: 建 DocumentFactory**

Create `database/factories/DocumentFactory.php`：
```php
<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Document> */
class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(3),
            'source' => null,
            'metadata' => [],
        ];
    }
}
```

- [ ] **Step 8: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=DocumentTest`
Expected: PASS（2 案）

- [ ] **Step 9: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(rag): documents 表、Document model 與 rag 設定

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 2: document_chunks 表（vector + HNSW）+ DocumentChunk model

**Files:**
- Create: `database/migrations/0001_01_01_000008_create_document_chunks_table.php`、`app/Models/DocumentChunk.php`、`database/factories/DocumentChunkFactory.php`
- Test: `tests/Feature/DocumentChunkTest.php`

**Interfaces:**
- Consumes: Task 1 `documents` 表/model、`config('rag.embedding_dimensions')`。
- Produces: `App\Models\DocumentChunk`（`id` uuid v7、`document_id`、`chunk_index` int、`content`、`metadata` array；`document()` belongsTo）；`document_chunks.embedding vector(1536)` 欄 + HNSW 索引 `document_chunks_embedding_hnsw`。

- [ ] **Step 1: 寫失敗測試**

Create `tests/Feature/DocumentChunkTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentChunk;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class DocumentChunkTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_chunk_created_with_uuid_v7_and_belongs_to_document(): void
    {
        $doc = Document::factory()->create();
        $chunk = DocumentChunk::factory()->for($doc)->create([
            'chunk_index' => 0,
            'content' => 'hello',
        ]);

        $this->assertSame('7', $chunk->id[14]);
        $this->assertSame($doc->id, $chunk->document_id);
        $this->assertSame(0, $chunk->chunk_index);
    }

    public function test_embedding_column_and_hnsw_index_exist(): void
    {
        // 走 owner 連線查 catalog（不受 RLS 影響）
        $owner = DB::connection('pgsql_owner');
        $col = $owner->selectOne(
            "select 1 from information_schema.columns
             where table_name='document_chunks' and column_name='embedding'"
        );
        $idx = $owner->selectOne(
            "select 1 from pg_indexes
             where tablename='document_chunks' and indexname='document_chunks_embedding_hnsw'"
        );

        $this->assertNotNull($col, 'embedding 欄應存在');
        $this->assertNotNull($idx, 'HNSW 索引應存在');
    }
}
```

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=DocumentChunkTest`
Expected: FAIL（`App\Models\DocumentChunk` 不存在）

- [ ] **Step 3: 建 document_chunks migration（含 raw vector 欄與 HNSW）**

Create `database/migrations/0001_01_01_000008_create_document_chunks_table.php`：
```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->integer('chunk_index');
            $table->text('content');
            $table->jsonb('metadata')->nullable();
            $table->timestamps();
            $table->index('document_id', 'document_chunks_document_id_index');
        });

        $dim = (int) config('rag.embedding_dimensions', 1536);
        DB::statement("ALTER TABLE document_chunks ADD COLUMN embedding vector({$dim})");
        DB::statement(
            'CREATE INDEX document_chunks_embedding_hnsw
             ON document_chunks USING hnsw (embedding vector_cosine_ops)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
```
> `$dim` 為 `(int)`，內插安全。`embedding` 欄 nullable（未指定 NOT NULL），生成屬引擎切片。

- [ ] **Step 4: 建 DocumentChunk model**

Create `app/Models/DocumentChunk.php`：
```php
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChunk extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['document_id', 'chunk_index', 'content', 'metadata'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'chunk_index' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
```
> `embedding` 不列入 `$fillable`/`casts`（向量讀寫屬引擎切片）。

- [ ] **Step 5: 建 DocumentChunkFactory**

Create `database/factories/DocumentChunkFactory.php`：
```php
<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DocumentChunk;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentChunk> */
class DocumentChunkFactory extends Factory
{
    protected $model = DocumentChunk::class;

    public function definition(): array
    {
        return [
            'chunk_index' => 0,
            'content' => $this->faker->paragraph(),
            'metadata' => null,
        ];
    }
}
```
> 不設 `embedding`（nullable）。`document_id` 由測試以 `->for($doc)` 提供。

- [ ] **Step 6: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=DocumentChunkTest`
Expected: PASS（2 案）

- [ ] **Step 7: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(rag): document_chunks 表（vector(1536)+HNSW）與 model

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 3: project_document pivot + ProjectDocument model + belongsToMany 權重

**Files:**
- Create: `database/migrations/0001_01_01_000009_create_project_document_table.php`、`app/Models/ProjectDocument.php`
- Modify: `app/Models/Project.php`（加 `documents()` belongsToMany）
- Test: `tests/Feature/ProjectDocumentTest.php`

**Interfaces:**
- Consumes: Task 1（Document）、既有 Project、`BelongsToProject` trait。
- Produces: `project_document` 表（`project_id`/`document_id`/`priority`/unique）；`App\Models\ProjectDocument`（uuid v7 + `BelongsToProject`，fillable `project_id,document_id,priority`）；`Project::documents()` 與 `Document::projects()` belongsToMany 帶 `pivot->priority`。

- [ ] **Step 1: 寫失敗測試**

Create `tests/Feature/ProjectDocumentTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Tenancy\ProjectContext;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ProjectDocumentTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_belongs_to_many_with_priority_pivot(): void
    {
        $project = Project::factory()->create();
        $doc = Document::factory()->create();

        // 設定情境：Task 4 為 project_document 加 WITH CHECK 後，寫入須屬當前專案
        app(ProjectContext::class)->setProject($project);
        ProjectDocument::create([
            'project_id' => $project->id,
            'document_id' => $doc->id,
            'priority' => 5,
        ]);

        // 走 owner 連線讀取，不受 Task 4 RLS 影響
        $loaded = Document::on('pgsql_owner')->with('projects')->find($doc->id);

        $this->assertCount(1, $loaded->projects);
        $this->assertSame($project->id, $loaded->projects->first()->id);
        $this->assertSame(5, (int) $loaded->projects->first()->pivot->priority);
    }

    public function test_pivot_has_uuid_v7_and_unique_constraint(): void
    {
        $project = Project::factory()->create();
        $doc = Document::factory()->create();

        app(ProjectContext::class)->setProject($project);
        $pivot = ProjectDocument::create([
            'project_id' => $project->id,
            'document_id' => $doc->id,
            'priority' => 0,
        ]);

        $this->assertSame('7', $pivot->id[14]);

        // 重複 (project_id, document_id) 應違反 unique
        $this->expectException(\Illuminate\Database\QueryException::class);
        ProjectDocument::create([
            'project_id' => $project->id,
            'document_id' => $doc->id,
            'priority' => 1,
        ]);
    }
}
```
> 用 owner 連線讀 `projects` 關聯，確保加 RLS 後仍通過。

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=ProjectDocumentTest`
Expected: FAIL（`App\Models\ProjectDocument` 不存在）

- [ ] **Step 3: 建 project_document migration**

Create `database/migrations/0001_01_01_000009_create_project_document_table.php`：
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
        Schema::create('project_document', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->integer('priority')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'document_id']);
            $table->index('project_id', 'project_document_project_id_index');
            $table->index('document_id', 'project_document_document_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_document');
    }
};
```

- [ ] **Step 4: 建 ProjectDocument model**

Create `app/Models/ProjectDocument.php`：
```php
<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectDocument extends Model
{
    use BelongsToProject;
    use HasUuids;

    protected $table = 'project_document';

    protected $fillable = ['project_id', 'document_id', 'priority'];

    protected function casts(): array
    {
        return ['priority' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
```
> 用 `BelongsToProject`（有 project_id）：全域 scope 與自動填 project_id 沿用既有模式。

- [ ] **Step 5: Project model 加 documents() 關聯**

在 `app/Models/Project.php` 加入（需 `use Illuminate\Database\Eloquent\Relations\BelongsToMany;`）：
```php
    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'project_document')
            ->withPivot('priority')
            ->withTimestamps();
    }
```

- [ ] **Step 6: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=ProjectDocumentTest`
Expected: PASS（2 案）

- [ ] **Step 7: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(rag): project_document pivot 與 priority 權重關聯

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 4: RLS policies（三表）+ 隔離與 cascade 測試

**Files:**
- Create: `database/migrations/0001_01_01_000010_enable_rls_on_knowledge_tables.php`、`tests/Feature/RagRlsIsolationTest.php`

**Interfaces:**
- Consumes: Task 1-3 三表。
- Produces: `documents`/`document_chunks`/`project_document` 三表的 RLS policy `tenant_isolation`。

- [ ] **Step 1: 寫失敗測試（RLS 隔離 + cascade）**

Create `tests/Feature/RagRlsIsolationTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Tenancy\ProjectContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class RagRlsIsolationTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** projects 無 RLS → app_user 可直接建 */
    private function makeProject(string $slug): string
    {
        $id = (string) Str::uuid();
        DB::insert(
            "insert into projects (id,name,slug,constitution,rejection_tone,settings,is_active,created_at,updated_at)
             values (?,?,?,?,?,?,?,now(),now())",
            [$id, $slug, $slug, '', '', '{}', true],
        );

        return $id;
    }

    /**
     * 全程 app_user(預設連線)單一交易：設情境 → 建 document/chunk/pivot。
     * documents/chunks 的 WITH CHECK(true) 允許插入；pivot WITH CHECK 比對情境。
     * 回傳 [docId, chunkId]。
     */
    private function seedLinkedDoc(string $projectId, string $slug): array
    {
        DB::statement("set app.current_project_id = '{$projectId}'");
        $docId = (string) Str::uuid();
        $chunkId = (string) Str::uuid();

        DB::insert(
            'insert into documents (id,title,metadata,created_at,updated_at) values (?,?,?,now(),now())',
            [$docId, 'doc-'.$slug, '{}'],
        );
        DB::insert(
            'insert into document_chunks (id,document_id,chunk_index,content,created_at,updated_at)
             values (?,?,?,?,now(),now())',
            [$chunkId, $docId, 0, 'content-'.$slug],
        );
        DB::insert(
            'insert into project_document (id,project_id,document_id,priority,created_at,updated_at)
             values (?,?,?,?,now(),now())',
            [(string) Str::uuid(), $projectId, $docId, 0],
        );

        return [$docId, $chunkId];
    }

    public function test_chunks_isolated_by_project_via_pivot(): void
    {
        $a = $this->makeProject('a');
        $b = $this->makeProject('b');
        [, $chunkA] = $this->seedLinkedDoc($a, 'a');
        [, $chunkB] = $this->seedLinkedDoc($b, 'b');

        DB::statement("set app.current_project_id = '{$a}'");
        $rows = DB::select('select id from document_chunks');
        $this->assertCount(1, $rows);
        $this->assertSame($chunkA, $rows[0]->id);

        DB::statement("set app.current_project_id = '{$b}'");
        $rows = DB::select('select id from document_chunks');
        $this->assertCount(1, $rows);
        $this->assertSame($chunkB, $rows[0]->id);
    }

    public function test_documents_isolated_by_project_via_pivot(): void
    {
        $a = $this->makeProject('a');
        $b = $this->makeProject('b');
        [$docA] = $this->seedLinkedDoc($a, 'a');
        $this->seedLinkedDoc($b, 'b');

        DB::statement("set app.current_project_id = '{$a}'");
        $rows = DB::select('select id from documents');
        $this->assertCount(1, $rows);
        $this->assertSame($docA, $rows[0]->id);
    }

    public function test_no_context_means_no_rows(): void
    {
        $a = $this->makeProject('a');
        $this->seedLinkedDoc($a, 'a');

        DB::statement("set app.current_project_id = ''");
        $this->assertCount(0, DB::select('select 1 from document_chunks'));
        $this->assertCount(0, DB::select('select 1 from documents'));
    }

    public function test_project_document_scoped_by_project_id(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $docA = Document::factory()->create();
        $docB = Document::factory()->create();

        app(ProjectContext::class)->setProject($a);
        ProjectDocument::create(['project_id' => $a->id, 'document_id' => $docA->id, 'priority' => 0]);
        app(ProjectContext::class)->setProject($b);
        ProjectDocument::create(['project_id' => $b->id, 'document_id' => $docB->id, 'priority' => 0]);

        // 情境 = B：只見 B 的 pivot
        $this->assertSame(1, ProjectDocument::query()->count());
        app(ProjectContext::class)->setProject($a);
        $this->assertSame(1, ProjectDocument::query()->count());
    }

    public function test_deleting_document_cascades_chunks_and_pivot(): void
    {
        // 純 FK cascade：全程 owner 單一連線（繞過 RLS，與隔離無關）
        $owner = DB::connection('pgsql_owner');
        $projectId = (string) Str::uuid();
        $docId = (string) Str::uuid();
        $chunkId = (string) Str::uuid();

        $owner->insert(
            "insert into projects (id,name,slug,constitution,rejection_tone,settings,is_active,created_at,updated_at)
             values (?,?,?,?,?,?,?,now(),now())",
            [$projectId, 'x', 'x', '', '', '{}', true],
        );
        $owner->insert('insert into documents (id,title,metadata,created_at,updated_at) values (?,?,?,now(),now())', [$docId, 'd', '{}']);
        $owner->insert('insert into document_chunks (id,document_id,chunk_index,content,created_at,updated_at) values (?,?,?,?,now(),now())', [$chunkId, $docId, 0, 'c']);
        $owner->insert('insert into project_document (id,project_id,document_id,priority,created_at,updated_at) values (?,?,?,?,now(),now())', [(string) Str::uuid(), $projectId, $docId, 0]);

        $owner->delete('delete from documents where id = ?', [$docId]);

        $this->assertCount(0, $owner->select('select 1 from document_chunks where id = ?', [$chunkId]));
        $this->assertCount(0, $owner->select('select 1 from project_document where document_id = ?', [$docId]));
    }
}
```
> RLS 隔離測試全程在 app_user 單一連線、以情境切換完成（同前一切片，避免跨連線交易可見性問題）；cascade 純 FK 行為走 owner 單一連線。

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=RagRlsIsolationTest`
Expected: FAIL（RLS 尚未啟用 → 隔離測試看到跨專案列 / count 不符）

- [ ] **Step 3: 建 RLS migration**

Create `database/migrations/0001_01_01_000010_enable_rls_on_knowledge_tables.php`：
```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // project_document：直接 project-scoped（USING + WITH CHECK）
        DB::statement('ALTER TABLE project_document ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY tenant_isolation ON project_document
             USING (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid)
             WITH CHECK (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid)"
        );

        // documents / document_chunks：經 pivot EXISTS（USING-only）
        DB::statement('ALTER TABLE documents ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY tenant_isolation ON documents
             USING (EXISTS (
                 SELECT 1 FROM project_document pd
                 WHERE pd.document_id = documents.id
                   AND pd.project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid
             ))
             WITH CHECK (true)"
        );

        DB::statement('ALTER TABLE document_chunks ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY tenant_isolation ON document_chunks
             USING (EXISTS (
                 SELECT 1 FROM project_document pd
                 WHERE pd.document_id = document_chunks.document_id
                   AND pd.project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid
             ))
             WITH CHECK (true)"
        );
    }

    public function down(): void
    {
        foreach (['project_document', 'documents', 'document_chunks'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
```
> 不用 FORCE（owner 匯入須繞過）。documents/chunks 用 `USING (EXISTS pivot)` 做**讀隔離** + `WITH CHECK (true)` 允許寫入 —— 關鍵：PostgreSQL 中 policy 省略 WITH CHECK 時會把 USING 當成 INSERT 檢查，導致「文件未連結前無法插入」的死結；`WITH CHECK (true)` 解此死結。安全性不減：租戶建的文件須經 `project_document`(project_id WITH CHECK)連到**自己的**專案才看得見 → 無法跨租戶注入或讀取。project_document 為直接 project-scoped（USING + WITH CHECK）。

- [ ] **Step 4: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=RagRlsIsolationTest`
Expected: PASS（5 案）—— chunks/documents 經 pivot 隔離、無 context 零列、project_document scope、cascade。

- [ ] **Step 5: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(rag): 知識庫三表 RLS（pivot EXISTS 共享隔離 + project_document scope）

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 5: ADR 0006 + 01_Database_Schema 補註 + 全套驗證

**Files:**
- Create: `docs/decisions/0006-multi-tenant-capable-framework.md`
- Modify: `docs/decisions/README.md`（索引）、`docs/specs/01_Database_Schema.md`（pivot RLS 補註）

**Interfaces:**
- Consumes: 全部前述 task。
- Produces: ADR 0006、更新文件。

- [ ] **Step 1: 建 ADR 0006**

Create `docs/decisions/0006-multi-tenant-capable-framework.md`：
```markdown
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
```

- [ ] **Step 2: 更新 ADR 索引**

在 `docs/decisions/README.md` 的索引表末加一列：
```markdown
| [0006](./0006-multi-tenant-capable-framework.md) | 框架維持多租戶能力（單/多租戶部署皆支援） | Accepted |
```

- [ ] **Step 3: 補註 01_Database_Schema.md**

在 `docs/specs/01_Database_Schema.md` 的 `documents & document_chunks` 段落補一行：
```markdown
*   **隔離**：`documents`/`document_chunks` 為共享資源（無 `project_id`），租戶隔離經 `project_document` pivot 的 RLS EXISTS 子查詢；`project_document` 本身以 `project_id` RLS 隔離（詳見 ADR 0002 與 RAG 知識庫切片）。
```

- [ ] **Step 4: 全套測試 + 工具鏈驗證**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail artisan test
./vendor/bin/sail pint --test
./vendor/bin/sail php ./vendor/bin/phpstan analyse --no-progress
```
Expected: 全套綠（含既有 16 案 + 本切片 DocumentTest/DocumentChunkTest/ProjectDocumentTest/RagRlsIsolationTest）；pint clean；phpstan no errors。
> 若 pint 反整檔，先 `./vendor/bin/sail pint` 再重跑 `--test`。

- [ ] **Step 5: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "docs(rag): ADR 0006 框架多租戶能力 + 01_Schema pivot RLS 補註

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

## 驗收對照（對應 spec Acceptance）

1. migrate:fresh 三表 + vector(1536) + HNSW + RLS → Task 1-4。
2. chunks/documents RLS 隔離 → Task 4 Step 4。
3. project_document project_id RLS → Task 4 Step 4。
4. belongsToMany priority pivot → Task 3 Step 6。
5. 全套 test 綠 + pint + phpstan → Task 5 Step 4。

## 收尾（全部 Task 完成後）

- [ ] 在 `docs/ai/progress/` 新增 `2026-06-18-db-rag-knowledge-impl.md`。
- [ ] 更新 `docs/ai/MEMORY.md`「當前狀態」「下一步」（下一步＝RAG 引擎切片：向量搜尋/chunking/embedding 生成）。
- [ ] 依 finishing-a-development-branch 收尾。
```
