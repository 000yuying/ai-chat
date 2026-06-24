<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EmbeddingStatus;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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

    private function attachDocument(Project $project, Document $document): void
    {
        DB::statement("set app.current_project_id = '{$project->id}'");
        DB::table('project_document')->insert([
            'id'          => (string) Str::uuid(),
            'project_id'  => $project->id,
            'document_id' => $document->id,
            'priority'    => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    public function test_job_updates_status_to_processing_then_completed(): void
    {
        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create([
            'source'           => 'Hello world test content',
            'embedding_status' => EmbeddingStatus::Pending,
        ]);
        $this->attachDocument($project, $document);

        Http::fake([
            'https://api.openai.com/v1/embeddings' => Http::response($this->fakeEmbeddingResponse()),
        ]);

        (new GenerateDocumentEmbeddingsJob($document->id, $project->id))->handle();

        // Re-set GUC: handle() calls forget() at end, so refresh() needs tenant context
        DB::statement("set app.current_project_id = '{$project->id}'");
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
        $this->attachDocument($project, $document);

        Http::fake([
            'https://api.openai.com/v1/embeddings' => Http::response([], 500),
        ]);

        $job = new GenerateDocumentEmbeddingsJob($document->id, $project->id);

        try {
            $job->handle();
        } catch (\Throwable $e) {
            $job->failed($e);
        }

        // Re-set GUC: handle()/failed() call forget() at end
        DB::statement("set app.current_project_id = '{$project->id}'");
        $document->refresh();
        $this->assertSame(EmbeddingStatus::Failed, $document->embedding_status);
    }

    public function test_job_sets_project_context_itself(): void
    {
        $project  = Project::factory()->create(['openai_api_key' => 'sk-test']);
        $document = Document::factory()->create([
            'source'           => 'Hello world test content',
            'embedding_status' => EmbeddingStatus::Pending,
        ]);

        // Attach without setting GUC — the job must establish its own context
        DB::statement("set app.current_project_id = '{$project->id}'");
        DB::table('project_document')->insert([
            'id'          => Str::orderedUuid()->toString(),
            'project_id'  => $project->id,
            'document_id' => $document->id,
            'priority'    => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        // Reset GUC — simulates a fresh queue worker connection
        DB::statement("set app.current_project_id = ''");

        Http::fake([
            'https://api.openai.com/v1/embeddings' => Http::response($this->fakeEmbeddingResponse()),
        ]);

        // Job must set its own project context — no manual GUC setup here
        (new GenerateDocumentEmbeddingsJob($document->id, $project->id))->handle();

        // Re-set GUC after job's forget(), so refresh() can find the record
        DB::statement("set app.current_project_id = '{$project->id}'");
        $document->refresh();
        $this->assertSame(EmbeddingStatus::Completed, $document->embedding_status);
    }

    public function test_job_fails_immediately_if_no_api_key(): void
    {
        $project  = Project::factory()->create(['openai_api_key' => null]);
        $document = Document::factory()->create([
            'source'           => 'Hello world test content',
            'embedding_status' => EmbeddingStatus::Pending,
        ]);
        $this->attachDocument($project, $document);

        Http::fake();

        (new GenerateDocumentEmbeddingsJob($document->id, $project->id))->handle();

        Http::assertNothingSent();
        $document->refresh();
        // status 維持 pending（fail() 不走 failed() hook）
        $this->assertSame(EmbeddingStatus::Pending, $document->embedding_status);
    }
}
