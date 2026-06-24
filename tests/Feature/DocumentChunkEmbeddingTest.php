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
        $doc = Document::on('pgsql_owner')->create(['title' => 't', 'source' => 'test source']);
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
