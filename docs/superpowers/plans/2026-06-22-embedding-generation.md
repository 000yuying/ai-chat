# Embedding 生成切片 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 實作完整的 embedding 生成鏈路：Document chunking → OpenAI API → 寫入 `document_chunks.embedding`，以及 query 文字 → Vector 轉換，含非同步 Job 與 Artisan re-embed command。

**Architecture:** `EmbeddingService` 封裝 chunking 與 OpenAI HTTP 呼叫，`GenerateDocumentEmbeddingsJob` 非同步包裝 service（`$tries=3`），`RagEmbedCommand` 提供同步補跑。觸發點為 Document attach 到 Project 後手動 dispatch Job。

**Tech Stack:** PHP 8.5, Laravel 13, pgvector/pgvector, Laravel Http facade（不引入 openai-php SDK）, PHPUnit 12

## Global Constraints

- 所有 PHP 檔案必須以 `declare(strict_types=1);` 開頭
- 禁止使用 `mixed` 型別；所有參數與回傳型別必須明確宣告
- 關鍵回傳方法必須標註 `#[NoDiscard]`
- API Key 必須從 `$project->openai_api_key` 取得（Laravel `encrypted` cast），絕不硬寫
- Embedding 維度：1536（`text-embedding-3-small`）
- 測試使用 `Tests\Concerns\RefreshDatabaseForOwner` trait（migration 走 `pgsql_owner`）
- Commit 格式：Conventional Commits（如 `feat(rag): ...`）

---

## 檔案結構

| 動作 | 路徑 | 職責 |
|------|------|------|
| Create | `database/migrations/YYYY_MM_DD_HHMMSS_add_openai_api_key_to_projects.php` | 加 `openai_api_key` 欄位 |
| Modify | `app/Models/Project.php` | 加 `openai_api_key` encrypted cast + fillable |
| Create | `app/Exceptions/EmbeddingException.php` | 語意化例外 |
| Create | `app/Rag/EmbeddingService.php` | chunking + OpenAI 呼叫 + query embedding |
| Create | `app/Jobs/GenerateDocumentEmbeddingsJob.php` | 非同步包裝，$tries=3 |
| Create | `app/Console/Commands/RagEmbedCommand.php` | `rag:embed` 同步補跑 |
| Create | `tests/Feature/EmbeddingServiceTest.php` | Http mock，chunking 邏輯，embedding 寫入 |
| Create | `tests/Feature/GenerateDocumentEmbeddingsJobTest.php` | Job dispatch、null key fail |
| Create | `tests/Feature/RagEmbedCommandTest.php` | Artisan command |

---

### Task 1：Migration + Project model（`openai_api_key`）

**Files:**
- Create: `database/migrations/YYYY_MM_DD_000000_add_openai_api_key_to_projects.php`
- Modify: `app/Models/Project.php`

**Interfaces:**
- Produces: `Project::$openai_api_key` — `string|null`，透過 Laravel `encrypted` cast 自動加解密

- [ ] **Step 1: 產生 migration**

```bash
php artisan make:migration add_openai_api_key_to_projects
```

- [ ] **Step 2: 填入 migration 內容**

開啟剛產生的檔案，內容改為：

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
        Schema::table('projects', function (Blueprint $table): void {
            $table->text('openai_api_key')->nullable()->after('settings');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('openai_api_key');
        });
    }
};
```

- [ ] **Step 3: 更新 `Project` model**

在 `app/Models/Project.php` 的 `$fillable` 陣列加入 `'openai_api_key'`，並在 `casts()` 加入：

```php
'openai_api_key' => 'encrypted',
```

完整 `casts()` 方法：

```php
protected function casts(): array
{
    return [
        'settings'        => 'array',
        'is_active'       => 'boolean',
        'openai_api_key'  => 'encrypted',
    ];
}
```

完整 `$fillable`：

```php
protected $fillable = [
    'name', 'slug', 'constitution', 'rejection_tone', 'settings', 'is_active', 'openai_api_key',
];
```

- [ ] **Step 4: 執行 migration**

```bash
php artisan migrate
```

Expected: migration 成功，`projects` 資料表多一個 `openai_api_key` 欄位。

- [ ] **Step 5: 驗證 encrypted cast**

```bash
php artisan tinker --execute="
\$p = App\Models\Project::factory()->create(['openai_api_key' => 'sk-test']);
echo \$p->fresh()->openai_api_key;
"
```

Expected: 輸出 `sk-test`（加解密透明）。

- [ ] **Step 6: Commit**

```bash
git add database/migrations/ app/Models/Project.php
git commit -m "feat(rag): projects 加 encrypted openai_api_key 欄位"
```

---

### Task 2：EmbeddingException

**Files:**
- Create: `app/Exceptions/EmbeddingException.php`

**Interfaces:**
- Produces: `EmbeddingException extends RuntimeException` — 供 `EmbeddingService` 與 Job 使用

- [ ] **Step 1: 建立例外類別**

```php
<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class EmbeddingException extends RuntimeException {}
```

存至 `app/Exceptions/EmbeddingException.php`。

- [ ] **Step 2: Commit**

```bash
git add app/Exceptions/EmbeddingException.php
git commit -m "feat(rag): 新增 EmbeddingException"
```

---

### Task 3：EmbeddingService（TDD）

**Files:**
- Create: `app/Rag/EmbeddingService.php`
- Create: `tests/Feature/EmbeddingServiceTest.php`

**Interfaces:**
- Consumes: `Project::$openai_api_key` (string|null)、`Document::$source` (string|null)、`Document::chunks()` HasMany、`EmbeddingException`
- Produces:
  - `EmbeddingService::__construct(Project $project): void`
  - `EmbeddingService::chunkAndEmbed(Document $document): void` — 清空舊 chunks，建新 chunks 並寫入 embedding
  - `EmbeddingService::embedQuery(string $query): Vector` — 回傳 1536 維 Vector

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/EmbeddingServiceTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Project;
use App\Rag\EmbeddingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Pgvector\Laravel\Vector;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class EmbeddingServiceTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** 產生假的 OpenAI embeddings API 回應（1536 維零向量） */
    private function fakeEmbeddingResponse(): array
    {
        return [
            'data'  => [['embedding' => array_fill(0, 1536, 0.0)]],
            'usage' => ['prompt_tokens' => 10, 'total_tokens' => 10],
        ];
    }

    public function test_chunk_and_embed_creates_chunks_with_embeddings(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeEmbeddingResponse())]);

        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create(['source' => 'hello world foo bar']);

        $service = new EmbeddingService($project);
        $service->chunkAndEmbed($document);

        $this->assertCount(1, $document->chunks()->get());
        $chunk = $document->chunks()->first();
        $this->assertInstanceOf(Vector::class, $chunk->embedding);
        $this->assertCount(1536, $chunk->embedding->toArray());
    }

    public function test_chunk_and_embed_replaces_old_chunks(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeEmbeddingResponse())]);

        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create(['source' => 'some text']);
        // 舊 chunk
        $document->chunks()->create(['chunk_index' => 0, 'content' => 'old', 'metadata' => []]);
        $this->assertCount(1, $document->chunks()->get());

        $service = new EmbeddingService($project);
        $service->chunkAndEmbed($document);

        $chunks = $document->chunks()->get();
        $this->assertCount(1, $chunks);
        $this->assertSame('some text', $chunks->first()->content);
    }

    public function test_chunk_and_embed_does_nothing_for_empty_source(): void
    {
        Http::fake();

        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create(['source' => '']);

        $service = new EmbeddingService($project);
        $service->chunkAndEmbed($document);

        Http::assertNothingSent();
        $this->assertCount(0, $document->chunks()->get());
    }

    public function test_chunk_and_embed_logs_usage(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeEmbeddingResponse())]);
        Log::spy();

        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create(['source' => 'log test']);

        (new EmbeddingService($project))->chunkAndEmbed($document);

        Log::shouldHaveReceived('info')
            ->with('embedding.usage', \Mockery::on(fn ($ctx) => isset($ctx['usage'], $ctx['project_id'])));
    }

    public function test_embed_query_returns_vector(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeEmbeddingResponse())]);

        $project = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $result  = (new EmbeddingService($project))->embedQuery('test query');

        $this->assertInstanceOf(Vector::class, $result);
        $this->assertCount(1536, $result->toArray());
    }

    public function test_openai_http_error_throws_embedding_exception(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([], 500)]);

        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create(['source' => 'fail me']);

        $this->expectException(\App\Exceptions\EmbeddingException::class);
        (new EmbeddingService($project))->chunkAndEmbed($document);
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
php artisan test tests/Feature/EmbeddingServiceTest.php
```

Expected: FAIL（`EmbeddingService` 不存在）。

- [ ] **Step 3: 確認 Document factory 有 `source` 欄位**

```bash
grep -n 'source' /home/yuying/ai-chat/database/factories/DocumentFactory.php
```

若無 `source` 欄位，在 factory 的 `definition()` 加入 `'source' => fake()->paragraph()`。同時確認 `documents` migration 有 `source` 欄位；若無，新增 migration 加入：
```php
$table->longText('source')->nullable();
```

- [ ] **Step 4: 實作 EmbeddingService**

建立 `app/Rag/EmbeddingService.php`：

```php
<?php

declare(strict_types=1);

namespace App\Rag;

use App\Exceptions\EmbeddingException;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Pgvector\Laravel\Vector;

class EmbeddingService
{
    public function __construct(private readonly Project $project) {}

    #[NoDiscard]
    public function chunkAndEmbed(Document $document): void
    {
        $chunks = $this->splitIntoChunks((string) ($document->source ?? ''));
        if (empty($chunks)) {
            return;
        }

        $document->chunks()->delete();

        foreach ($chunks as $index => $content) {
            $chunk = $document->chunks()->create([
                'chunk_index' => $index,
                'content'     => $content,
                'metadata'    => [],
            ]);

            $embedding = $this->callOpenAI($content);
            $chunk->update(['embedding' => $embedding]);
        }
    }

    #[NoDiscard]
    public function embedQuery(string $query): Vector
    {
        return $this->callOpenAI($query);
    }

    /** @return string[] */
    private function splitIntoChunks(string $text): array
    {
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($words)) {
            return [];
        }

        return array_map(
            fn (array $group): string => implode(' ', $group),
            array_chunk($words, 512),
        );
    }

    private function callOpenAI(string $input): Vector
    {
        $response = Http::withToken((string) $this->project->openai_api_key)
            ->post('https://api.openai.com/v1/embeddings', [
                'model' => 'text-embedding-3-small',
                'input' => $input,
            ]);

        if ($response->failed()) {
            throw new EmbeddingException("OpenAI API error: {$response->status()}");
        }

        $data = $response->json();

        Log::info('embedding.usage', [
            'usage'      => $data['usage'],
            'project_id' => $this->project->id,
        ]);

        return new Vector($data['data'][0]['embedding']);
    }
}
```

- [ ] **Step 5: 執行測試確認通過**

```bash
php artisan test tests/Feature/EmbeddingServiceTest.php
```

Expected: 全部 PASS。

- [ ] **Step 6: 執行全套測試確認無回歸**

```bash
php artisan test
```

Expected: 全部 PASS。

- [ ] **Step 7: Commit**

```bash
git add app/Rag/EmbeddingService.php tests/Feature/EmbeddingServiceTest.php
git commit -m "feat(rag): EmbeddingService chunking + OpenAI embed"
```

---

### Task 4：GenerateDocumentEmbeddingsJob（TDD）

**Files:**
- Create: `app/Jobs/GenerateDocumentEmbeddingsJob.php`
- Create: `tests/Feature/GenerateDocumentEmbeddingsJobTest.php`

**Interfaces:**
- Consumes: `EmbeddingService::chunkAndEmbed(Document)`、`Project::$openai_api_key`
- Produces: `GenerateDocumentEmbeddingsJob::__construct(Document $document, Project $project)`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/GenerateDocumentEmbeddingsJobTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\EmbeddingException;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class GenerateDocumentEmbeddingsJobTest extends TestCase
{
    use RefreshDatabaseForOwner;

    private function fakeEmbeddingResponse(): array
    {
        return [
            'data'  => [['embedding' => array_fill(0, 1536, 0.0)]],
            'usage' => ['prompt_tokens' => 5, 'total_tokens' => 5],
        ];
    }

    public function test_job_has_three_tries(): void
    {
        $project  = Project::factory()->create(['openai_api_key' => 'sk-x']);
        $document = Document::factory()->create(['source' => 'hi']);
        $job      = new GenerateDocumentEmbeddingsJob($document, $project);

        $this->assertSame(3, $job->tries);
    }

    public function test_job_dispatches_to_queue(): void
    {
        Queue::fake();

        $project  = Project::factory()->create(['openai_api_key' => 'sk-x']);
        $document = Document::factory()->create(['source' => 'hi']);

        GenerateDocumentEmbeddingsJob::dispatch($document, $project);

        Queue::assertPushed(GenerateDocumentEmbeddingsJob::class);
    }

    public function test_job_handle_embeds_document(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeEmbeddingResponse())]);

        $project  = Project::factory()->create(['openai_api_key' => 'sk-x']);
        $document = Document::factory()->create(['source' => 'embed me']);

        (new GenerateDocumentEmbeddingsJob($document, $project))->handle();

        $this->assertCount(1, $document->chunks()->whereNotNull('embedding')->get());
    }

    public function test_job_fails_immediately_when_api_key_is_null(): void
    {
        Http::fake();

        $project  = Project::factory()->create(['openai_api_key' => null]);
        $document = Document::factory()->create(['source' => 'test']);

        $this->expectException(EmbeddingException::class);
        (new GenerateDocumentEmbeddingsJob($document, $project))->handle();

        Http::assertNothingSent();
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
php artisan test tests/Feature/GenerateDocumentEmbeddingsJobTest.php
```

Expected: FAIL（`GenerateDocumentEmbeddingsJob` 不存在）。

- [ ] **Step 3: 實作 Job**

建立 `app/Jobs/GenerateDocumentEmbeddingsJob.php`：

```php
<?php

declare(strict_types=1);

namespace App\Jobs;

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
        public readonly Project $project,
    ) {}

    public function handle(): void
    {
        if ($this->project->openai_api_key === null) {
            throw new EmbeddingException("Project {$this->project->id} has no OpenAI API key.");
        }

        (new EmbeddingService($this->project))->chunkAndEmbed($this->document);
    }
}
```

- [ ] **Step 4: 執行測試**

```bash
php artisan test tests/Feature/GenerateDocumentEmbeddingsJobTest.php
```

Expected: 全部 PASS。

- [ ] **Step 5: 執行全套測試**

```bash
php artisan test
```

Expected: 全部 PASS。

- [ ] **Step 6: Commit**

```bash
git add app/Jobs/GenerateDocumentEmbeddingsJob.php tests/Feature/GenerateDocumentEmbeddingsJobTest.php
git commit -m "feat(rag): GenerateDocumentEmbeddingsJob 非同步 embedding"
```

---

### Task 5：RagEmbedCommand（TDD）

**Files:**
- Create: `app/Console/Commands/RagEmbedCommand.php`
- Create: `tests/Feature/RagEmbedCommandTest.php`

**Interfaces:**
- Consumes: `EmbeddingService::chunkAndEmbed(Document)`、`Document::findOrFail()`、`Project::findOrFail()`
- Produces: Artisan command `rag:embed {document_id} {project_id}`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/RagEmbedCommandTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class RagEmbedCommandTest extends TestCase
{
    use RefreshDatabaseForOwner;

    private function fakeEmbeddingResponse(): array
    {
        return [
            'data'  => [['embedding' => array_fill(0, 1536, 0.0)]],
            'usage' => ['prompt_tokens' => 5, 'total_tokens' => 5],
        ];
    }

    public function test_command_embeds_document_successfully(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeEmbeddingResponse())]);

        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create(['source' => 'hello artisan']);

        $this->artisan('rag:embed', [
            'document_id' => $document->id,
            'project_id'  => $project->id,
        ])->assertExitCode(0);

        $this->assertCount(1, $document->chunks()->whereNotNull('embedding')->get());
    }

    public function test_command_fails_when_api_key_is_null(): void
    {
        $project  = Project::factory()->create(['openai_api_key' => null]);
        $document = Document::factory()->create(['source' => 'some text']);

        $this->artisan('rag:embed', [
            'document_id' => $document->id,
            'project_id'  => $project->id,
        ])->assertExitCode(1);
    }

    public function test_command_fails_when_document_not_found(): void
    {
        $project = Project::factory()->create(['openai_api_key' => 'sk-test']);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $this->artisan('rag:embed', [
            'document_id' => '00000000-0000-0000-0000-000000000000',
            'project_id'  => $project->id,
        ]);
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
php artisan test tests/Feature/RagEmbedCommandTest.php
```

Expected: FAIL（`rag:embed` command 不存在）。

- [ ] **Step 3: 實作 Command**

建立 `app/Console/Commands/RagEmbedCommand.php`：

```php
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\EmbeddingException;
use App\Models\Document;
use App\Models\Project;
use App\Rag\EmbeddingService;
use Illuminate\Console\Command;

class RagEmbedCommand extends Command
{
    protected $signature   = 'rag:embed {document_id} {project_id}';
    protected $description = 'Re-generate embeddings for a document synchronously';

    public function handle(): int
    {
        $document = Document::findOrFail($this->argument('document_id'));
        $project  = Project::findOrFail($this->argument('project_id'));

        if ($project->openai_api_key === null) {
            $this->error("Project {$project->id} has no OpenAI API key.");

            return Command::FAILURE;
        }

        (new EmbeddingService($project))->chunkAndEmbed($document);

        $this->info("Embeddings generated for document {$document->id}.");

        return Command::SUCCESS;
    }
}
```

- [ ] **Step 4: 執行測試**

```bash
php artisan test tests/Feature/RagEmbedCommandTest.php
```

Expected: 全部 PASS。

- [ ] **Step 5: 執行全套測試**

```bash
php artisan test
```

Expected: 全部 PASS。

- [ ] **Step 6: Commit**

```bash
git add app/Console/Commands/RagEmbedCommand.php tests/Feature/RagEmbedCommandTest.php
git commit -m "feat(rag): rag:embed Artisan command 同步補跑 embedding"
```

---

## 完成驗證

```bash
php artisan test
```

Expected：全套測試（含既有 33 個）全部 PASS，無任何回歸。
