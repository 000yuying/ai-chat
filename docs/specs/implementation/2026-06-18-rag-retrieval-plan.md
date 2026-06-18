# RAG 檢索核心 (RAG Retrieval Core) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 提供 `RetrievalService`：給定已算好的 query 向量 + 當前專案情境，回傳依「cosine 相似度 + priority 加權」排序的 `document_chunks`，租戶隔離由既有 RLS 自動完成。

**Architecture:** 用 `pgvector/pgvector` 套件把 `document_chunks.embedding` 以 Eloquent `Vector` cast 讀寫。`RetrievalService` 以單一查詢（JOIN `project_document` 取 priority；RLS 自動過濾到當前專案）依 cosine 距離取候選，再以 `final_score = similarity + priority × boost` 重排取前 N。

**Tech Stack:** Laravel 13、PHP 8.5（Sail）、PostgreSQL 18 + pgvector、`pgvector/pgvector`、PHPUnit 12、Larastan、Pint。

## Global Constraints

- 所有 PHP/artisan/composer 指令透過 `./vendor/bin/sail`（容器 = PHP 8.5）。
- 每個 PHP 檔開頭 `declare(strict_types=1);`。
- 租戶隔離靠既有 **RLS 自動**（`document_chunks`/`project_document` 受當前 `app.current_project_id` 約束）；retrieval 不另寫 project 過濾。
- 排序：候選 `ORDER BY embedding <=> :q`（cosine 距離）取 `config('rag.candidate_limit')` 筆，再 `final_score = (1 - distance) + priority × config('rag.priority_boost')` 由大到小取 `limit`。
- 輸入為**已算好的 query 向量**（`Pgvector\Laravel\Vector` 或 float 陣列）；文字→向量不在本切片。
- 測試以 owner 連線種入資料（含 1536 維稀疏向量 helper）；以預設 app_user 情境查詢。
- 用 `Tests\Concerns\RefreshDatabaseForOwner`。Conventional Commits + `Co-Authored-By`。工作分支 `feat/rag-retrieval`（已建立）。

---

### Task 1: pgvector 套件 + 設定 + DocumentChunk 向量 cast

**Files:**
- Modify: `composer.json`/`composer.lock`（新增 pgvector/pgvector）、`config/rag.php`、`.env.example`、`app/Models/DocumentChunk.php`
- Test: `tests/Feature/DocumentChunkEmbeddingTest.php`

**Interfaces:**
- Consumes: 既有 `documents`/`document_chunks` 表與 models。
- Produces: `DocumentChunk.embedding` 可經 Eloquent 以 `Pgvector\Laravel\Vector` 讀寫；`config('rag.priority_boost')`（float）、`config('rag.candidate_limit')`（int）。

- [ ] **Step 1: 安裝 pgvector 套件**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail composer require pgvector/pgvector --no-interaction 2>&1 | tail -5
```
Expected: 安裝成功。
> 若與 PHP 8.5 / Laravel 13 衝突，停下回報（勿 `--ignore-platform-reqs`）。

- [ ] **Step 2: 寫失敗測試**

Create `tests/Feature/DocumentChunkEmbeddingTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentChunk;
use Pgvector\Laravel\Vector;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class DocumentChunkEmbeddingTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** 產生 1536 維陣列，指定索引設值，其餘為 0 */
    private function vecArray(array $set): array
    {
        $arr = array_fill(0, 1536, 0.0);
        foreach ($set as $i => $v) {
            $arr[$i] = (float) $v;
        }

        return $arr;
    }

    public function test_embedding_round_trips_as_vector(): void
    {
        // 走 owner 連線：繞過 RLS，純測 cast
        $doc = Document::on('pgsql_owner')->create(['title' => 't']);
        $chunk = DocumentChunk::on('pgsql_owner')->create([
            'document_id' => $doc->id,
            'chunk_index' => 0,
            'content' => 'c',
            'embedding' => new Vector($this->vecArray([0 => 0.1, 1 => 0.2, 2 => 0.3])),
        ]);

        $reloaded = DocumentChunk::on('pgsql_owner')->findOrFail($chunk->id);

        $this->assertInstanceOf(Vector::class, $reloaded->embedding);
        $values = $reloaded->embedding->toArray();
        $this->assertCount(1536, $values);
        $this->assertEqualsWithDelta(0.1, $values[0], 0.0001);
        $this->assertEqualsWithDelta(0.2, $values[1], 0.0001);
        $this->assertEqualsWithDelta(0.0, $values[3], 0.0001);
    }

    public function test_rag_config_values(): void
    {
        $this->assertSame(0.1, config('rag.priority_boost'));
        $this->assertSame(50, config('rag.candidate_limit'));
    }
}
```

- [ ] **Step 3: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=DocumentChunkEmbeddingTest`
Expected: FAIL（embedding 未設 cast / config 鍵不存在）

- [ ] **Step 4: config/rag.php 加 priority_boost 與 candidate_limit**

把 `config/rag.php` 改為：
```php
<?php

declare(strict_types=1);

return [
    'embedding_dimensions' => (int) env('RAG_EMBEDDING_DIMENSIONS', 1536),
    'priority_boost' => (float) env('RAG_PRIORITY_BOOST', 0.1),
    'candidate_limit' => (int) env('RAG_CANDIDATE_LIMIT', 50),
];
```

- [ ] **Step 5: .env.example 加對應變數**

在 `.env.example` 的 RAG 區塊（`RAG_EMBEDDING_DIMENSIONS` 附近）加入：
```dotenv
RAG_PRIORITY_BOOST=0.1
RAG_CANDIDATE_LIMIT=50
```

- [ ] **Step 6: DocumentChunk 加 embedding cast 與 fillable**

在 `app/Models/DocumentChunk.php`：
- `use Pgvector\Laravel\Vector;`
- `$fillable` 加入 `'embedding'`（成為 `['document_id', 'chunk_index', 'content', 'metadata', 'embedding']`）。
- `casts()` 回傳值加入 `'embedding' => Vector::class`：
```php
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'chunk_index' => 'integer',
            'embedding' => \Pgvector\Laravel\Vector::class,
        ];
    }
```

- [ ] **Step 7: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=DocumentChunkEmbeddingTest`
Expected: PASS（2 案）

- [ ] **Step 8: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(rag): pgvector 套件、embedding Vector cast 與檢索設定

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 2: RetrievalService（相似度 + priority 加權）

**Files:**
- Create: `app/Rag/RetrievalService.php`、`tests/Feature/RetrievalServiceTest.php`

**Interfaces:**
- Consumes: Task 1 的 `DocumentChunk.embedding` cast、`config('rag.*')`；既有 RLS、`ProjectContext`。
- Produces: `App\Rag\RetrievalService`：
  - `search(Vector|array $queryEmbedding, int $limit = 5): \Illuminate\Support\Collection`（回傳 `DocumentChunk`，各帶 `similarity`/`priority`/`final_score`，依 `final_score` 由大到小）
  - `maxScore(\Illuminate\Support\Collection $results): ?float`

- [ ] **Step 1: 寫失敗測試**

Create `tests/Feature/RetrievalServiceTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Rag\RetrievalService;
use App\Tenancy\ProjectContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pgvector\Laravel\Vector;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class RetrievalServiceTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** 1536 維稀疏向量字面值 */
    private function vec(array $set): string
    {
        $arr = array_fill(0, 1536, 0.0);
        foreach ($set as $i => $v) {
            $arr[$i] = (float) $v;
        }

        return '['.implode(',', $arr).']';
    }

    /** 以 owner 建 project（無 RLS） */
    private function makeProject(string $slug): string
    {
        $id = (string) Str::uuid();
        DB::connection('pgsql_owner')->insert(
            "insert into projects (id,name,slug,constitution,rejection_tone,settings,is_active,created_at,updated_at)
             values (?,?,?,?,?,?,?,now(),now())",
            [$id, $slug, $slug, '', '', '{}', true],
        );

        return $id;
    }

    /** 以 owner 建 document + chunk(embedding) + pivot(priority)。回傳 chunkId */
    private function seedChunk(string $projectId, string $embeddingVec, int $priority): string
    {
        $owner = DB::connection('pgsql_owner');
        $docId = (string) Str::uuid();
        $chunkId = (string) Str::uuid();
        $owner->insert('insert into documents (id,title,metadata,created_at,updated_at) values (?,?,?,now(),now())', [$docId, 'd', '{}']);
        $owner->insert(
            'insert into document_chunks (id,document_id,chunk_index,content,embedding,created_at,updated_at)
             values (?,?,?,?,?::vector,now(),now())',
            [$chunkId, $docId, 0, 'c', $embeddingVec],
        );
        $owner->insert(
            'insert into project_document (id,project_id,document_id,priority,created_at,updated_at)
             values (?,?,?,?,now(),now())',
            [(string) Str::uuid(), $projectId, $docId, $priority],
        );

        return $chunkId;
    }

    public function test_orders_by_similarity_when_priority_equal(): void
    {
        $p = $this->makeProject('p');
        $near = $this->seedChunk($p, $this->vec([0 => 1.0]), 0);           // 與 query 完全對齊
        $far = $this->seedChunk($p, $this->vec([0 => 1.0, 1 => 1.0]), 0);  // 部分對齊（較低相似度）

        app(ProjectContext::class)->setProject($p);
        $results = app(RetrievalService::class)->search(new Vector($this->vecArrayFrom([0 => 1.0])));

        $this->assertSame($near, $results->first()->id);
        $this->assertSame($far, $results->last()->id);
    }

    public function test_priority_boost_lifts_lower_similarity_chunk(): void
    {
        $p = $this->makeProject('p');
        $highSimLowPrio = $this->seedChunk($p, $this->vec([0 => 1.0]), 0);            // sim=1.0, final=1.0
        $lowSimHighPrio = $this->seedChunk($p, $this->vec([0 => 1.0, 1 => 0.2]), 5);  // sim≈0.98, final≈0.98+0.5

        app(ProjectContext::class)->setProject($p);
        $results = app(RetrievalService::class)->search(new Vector($this->vecArrayFrom([0 => 1.0])));

        // boost(0.1) × priority(5) = 0.5 把 lowSimHighPrio 推到最前
        $this->assertSame($lowSimHighPrio, $results->first()->id);
    }

    public function test_rls_isolates_other_project_chunks(): void
    {
        $a = $this->makeProject('a');
        $b = $this->makeProject('b');
        $chunkA = $this->seedChunk($a, $this->vec([0 => 1.0]), 0);
        $this->seedChunk($b, $this->vec([0 => 1.0]), 0);

        app(ProjectContext::class)->setProject($a);
        $results = app(RetrievalService::class)->search(new Vector($this->vecArrayFrom([0 => 1.0])));

        $this->assertCount(1, $results);
        $this->assertSame($chunkA, $results->first()->id);
    }

    public function test_max_score_and_limit(): void
    {
        $p = $this->makeProject('p');
        $this->seedChunk($p, $this->vec([0 => 1.0]), 0);
        $this->seedChunk($p, $this->vec([0 => 1.0, 1 => 1.0]), 0);
        $this->seedChunk($p, $this->vec([0 => 1.0, 1 => 1.0, 2 => 1.0]), 0);

        app(ProjectContext::class)->setProject($p);
        $service = app(RetrievalService::class);
        $results = $service->search(new Vector($this->vecArrayFrom([0 => 1.0])), 2);

        $this->assertCount(2, $results);                                  // limit 生效
        $this->assertEqualsWithDelta(1.0, $service->maxScore($results), 0.0001); // 最相似者 sim≈1
        $this->assertNull($service->maxScore(collect()));                 // 空集合
    }

    /** query 向量陣列（1536 維） */
    private function vecArrayFrom(array $set): array
    {
        $arr = array_fill(0, 1536, 0.0);
        foreach ($set as $i => $v) {
            $arr[$i] = (float) $v;
        }

        return $arr;
    }
}
```

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=RetrievalServiceTest`
Expected: FAIL（`App\Rag\RetrievalService` 不存在）

- [ ] **Step 3: 建 RetrievalService**

Create `app/Rag/RetrievalService.php`：
```php
<?php

declare(strict_types=1);

namespace App\Rag;

use App\Models\DocumentChunk;
use Illuminate\Support\Collection;
use Pgvector\Laravel\Vector;

class RetrievalService
{
    /**
     * @return Collection<int, DocumentChunk>
     */
    public function search(Vector|array $queryEmbedding, int $limit = 5): Collection
    {
        $vector = $queryEmbedding instanceof Vector ? $queryEmbedding : new Vector($queryEmbedding);
        $vectorString = (string) $vector;
        $boost = (float) config('rag.priority_boost', 0.1);
        $candidateLimit = (int) config('rag.candidate_limit', 50);

        // 候選：依 cosine 距離取 top-N。RLS 自動把 document_chunks/project_document
        // 過濾到當前專案連結的文件，JOIN 取得該專案對此文件的 priority。
        $candidates = DocumentChunk::query()
            ->join('project_document', 'project_document.document_id', '=', 'document_chunks.document_id')
            ->whereNotNull('document_chunks.embedding')
            ->select('document_chunks.*')
            ->selectRaw('(1 - (document_chunks.embedding <=> ?::vector)) as similarity', [$vectorString])
            ->addSelect('project_document.priority as priority')
            ->orderByRaw('document_chunks.embedding <=> ?::vector', [$vectorString])
            ->limit($candidateLimit)
            ->get();

        return $candidates
            ->each(function (DocumentChunk $chunk) use ($boost): void {
                $chunk->final_score = (float) $chunk->similarity + ((int) $chunk->priority * $boost);
            })
            ->sortByDesc('final_score')
            ->values()
            ->take($limit);
    }

    public function maxScore(Collection $results): ?float
    {
        if ($results->isEmpty()) {
            return null;
        }

        return (float) $results->max('similarity');
    }
}
```
> `?::vector` 明確轉型，避免 unknown 型別歧義。binding 順序：selectRaw 的 `?` 屬 select 綁定、orderByRaw 的 `?` 屬 order 綁定，編譯後依子句順序對位，兩個 `$vectorString` 正確落位。

- [ ] **Step 4: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=RetrievalServiceTest`
Expected: PASS（4 案）—— 相似度排序、priority 加權、RLS 隔離、maxScore+limit。

- [ ] **Step 5: 全套 + 工具鏈**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail artisan test
./vendor/bin/sail pint --test
./vendor/bin/sail php ./vendor/bin/phpstan analyse --no-progress
```
Expected: 全套綠（既有 + DocumentChunkEmbeddingTest + RetrievalServiceTest）；pint clean；phpstan no errors。
> 若 phpstan 對動態屬性 `$chunk->similarity`/`final_score` 報錯，於 `RetrievalService` 或 DocumentChunk 適度標註（如 `@property` docblock）；若 pint 反整檔，先 `sail pint` 再重跑。

- [ ] **Step 6: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(rag): RetrievalService 相似度+priority 加權檢索

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

## 驗收對照（對應 spec Acceptance）

1. pgvector 安裝 + embedding Eloquent 讀寫 → Task 1。
2. RetrievalService 相似度+priority 排序、limit → Task 2 Step 4。
3. priority boost 效應 → Task 2（test_priority_boost_lifts_lower_similarity_chunk）。
4. RLS 隔離於檢索 → Task 2（test_rls_isolates_other_project_chunks）。
5. 全套 test 綠 + pint + phpstan → Task 2 Step 5。

## 收尾（全部 Task 完成後）

- [ ] `docs/ai/progress/` 新增 `2026-06-18-rag-retrieval-impl.md`。
- [ ] 更新 `docs/ai/MEMORY.md`（下一步＝embedding 生成切片）。
- [ ] 依 finishing-a-development-branch 收尾。
```
