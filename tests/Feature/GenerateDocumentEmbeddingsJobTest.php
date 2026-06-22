<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\EmbeddingException;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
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

        // RLS on document_chunks requires a project_document pivot entry and the GUC set.
        DB::statement("set app.current_project_id = '{$project->id}'");
        DB::table('project_document')->insert([
            'id'          => (string) Str::uuid(),
            'project_id'  => $project->id,
            'document_id' => $document->id,
            'priority'    => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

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
