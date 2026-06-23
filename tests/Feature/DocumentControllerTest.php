<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EmbeddingStatus;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class DocumentControllerTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_store_creates_document_and_dispatches_job(): void
    {
        Queue::fake();

        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", [
            'title'  => '產品說明書',
            'source' => '這是產品說明文字內容。',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['id', 'title', 'embedding_status'])
            ->assertJsonFragment([
                'title'            => '產品說明書',
                'embedding_status' => 'pending',
            ]);

        $this->assertDatabaseHas('documents', [
            'title'            => '產品說明書',
            'embedding_status' => 'pending',
        ]);

        Queue::assertPushed(GenerateDocumentEmbeddingsJob::class);
    }

    public function test_store_requires_title_and_source(): void
    {
        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'source']);
    }

    public function test_store_attaches_document_to_project_with_priority(): void
    {
        Queue::fake();

        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", [
            'title'    => '優先文件',
            'source'   => '高優先級內容',
            'priority' => 5,
        ]);

        $response->assertStatus(201);

        $documentId = $response->json('id');

        $pivot = DB::table('project_document')
            ->where('project_id', $project->id)
            ->where('document_id', $documentId)
            ->first();

        $this->assertNotNull($pivot);
        $this->assertSame(5, (int) $pivot->priority);
    }

    public function test_store_uses_default_priority_zero(): void
    {
        Queue::fake();

        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", [
            'title'  => '預設優先文件',
            'source' => '一般內容',
        ]);

        $response->assertStatus(201);

        $documentId = $response->json('id');

        $pivot = DB::table('project_document')
            ->where('project_id', $project->id)
            ->where('document_id', $documentId)
            ->first();

        $this->assertSame(0, (int) $pivot->priority);
    }

    public function test_show_returns_document_with_embedding_status(): void
    {
        Queue::fake();

        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/documents", [
            'title'  => '查詢測試文件',
            'source' => '內容',
        ]);
        $response->assertStatus(201);
        $documentId = $response->json('id');

        $getResponse = $this->getJson("/api/projects/{$project->id}/documents/{$documentId}");

        $getResponse->assertStatus(200)
            ->assertJsonFragment([
                'id'               => $documentId,
                'title'            => '查詢測試文件',
                'embedding_status' => 'pending',
            ]);
    }

    public function test_show_returns_404_for_unknown_document(): void
    {
        $project    = Project::factory()->create(['is_active' => true]);
        $missingId  = '01920000-0000-7000-8000-000000000000';

        $this->getJson("/api/projects/{$project->id}/documents/{$missingId}")
            ->assertStatus(404);
    }
}
