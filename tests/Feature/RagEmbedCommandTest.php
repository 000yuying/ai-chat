<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Tenancy\ProjectContext;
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

        $project = Project::factory()->create(['openai_api_key' => 'sk-test']);
        app(ProjectContext::class)->setProject($project);

        $document = Document::factory()->create(['source' => 'hello artisan']);
        ProjectDocument::create(['project_id' => $project->id, 'document_id' => $document->id, 'priority' => 0]);

        $this->artisan('rag:embed', [
            'document_id' => $document->id,
            'project_id'  => $project->id,
        ])->assertExitCode(0);

        $this->assertCount(1, $document->chunks()->whereNotNull('embedding')->get());
    }

    public function test_command_fails_when_api_key_is_null(): void
    {
        $project = Project::factory()->create(['openai_api_key' => null]);
        app(ProjectContext::class)->setProject($project);

        $document = Document::factory()->create(['source' => 'some text']);
        ProjectDocument::create(['project_id' => $project->id, 'document_id' => $document->id, 'priority' => 0]);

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
