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

    /** 建立 project_document pivot 並設定 RLS GUC，使 app_user 可見 chunks */
    private function attachDocument(\App\Models\Project $project, \App\Models\Document $document): void
    {
        \Illuminate\Support\Facades\DB::statement(
            "set app.current_project_id = '{$project->id}'"
        );
        \Illuminate\Support\Facades\DB::table('project_document')->insert([
            'id'          => (string) \Illuminate\Support\Str::uuid(),
            'project_id'  => $project->id,
            'document_id' => $document->id,
            'priority'    => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    public function test_chunk_and_embed_creates_chunks_with_embeddings(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeEmbeddingResponse())]);

        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create(['source' => 'hello world foo bar']);
        $this->attachDocument($project, $document);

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
        $this->attachDocument($project, $document);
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
        $this->attachDocument($project, $document);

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
        $this->attachDocument($project, $document);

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
        $this->attachDocument($project, $document);

        $this->expectException(\App\Exceptions\EmbeddingException::class);
        (new EmbeddingService($project))->chunkAndEmbed($document);
    }
}
