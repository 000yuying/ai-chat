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

    /** 以 app_user（預設連線）建 project（無 RLS） */
    private function makeProject(string $slug): string
    {
        $id = (string) Str::uuid();
        DB::insert(
            'insert into projects (id,name,slug,constitution,rejection_tone,settings,is_active,created_at,updated_at)
             values (?,?,?,?,?,?,?,now(),now())',
            [$id, $slug, $slug, '', '', '{}', true],
        );

        return $id;
    }

    /** 以 app_user（預設連線）建 document + chunk(embedding) + pivot(priority)。回傳 chunkId */
    private function seedChunk(string $projectId, string $embeddingVec, int $priority): string
    {
        DB::statement("set app.current_project_id = '{$projectId}'");
        $docId = (string) Str::uuid();
        $chunkId = (string) Str::uuid();
        DB::insert('insert into documents (id,title,metadata,source,created_at,updated_at) values (?,?,?,?,now(),now())', [$docId, 'd', '{}', 'test']);
        DB::insert(
            'insert into document_chunks (id,document_id,chunk_index,content,embedding,created_at,updated_at)
             values (?,?,?,?,?::vector,now(),now())',
            [$chunkId, $docId, 0, 'c', $embeddingVec],
        );
        DB::insert(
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
