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
             where table_name='document_chunks' and column_name='embedding' and udt_name='vector'"
        );
        $idx = $owner->selectOne(
            "select 1 from pg_indexes
             where tablename='document_chunks'
               and indexname='document_chunks_embedding_hnsw'
               and indexdef ilike '%using hnsw%'"
        );

        $this->assertNotNull($col, 'embedding 欄應存在');
        $this->assertNotNull($idx, 'HNSW 索引應存在');
    }
}
