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
            $table->comment('文件分塊與向量（共享；隔離經 project_document pivot 的 RLS）');
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete()->comment('所屬文件');
            $table->integer('chunk_index')->comment('分塊在文件內的順序');
            $table->text('content')->comment('分塊文字內容');
            $table->jsonb('metadata')->nullable()->comment('分塊中繼資料（JSON，預留）');
            $table->timestamps();
            $table->index('document_id', 'document_chunks_document_id_index');
        });

        $dim = (int) config('rag.embedding_dimensions', 1536);
        DB::statement("ALTER TABLE document_chunks ADD COLUMN embedding vector({$dim})");
        DB::statement("COMMENT ON COLUMN document_chunks.embedding IS 'Embedding 向量（pgvector，HNSW cosine 索引；生成屬非同步，可為 NULL）'");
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
