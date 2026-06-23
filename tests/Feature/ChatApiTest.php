<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pgvector\Laravel\Vector;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ChatApiTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_create_conversation_returns_201_with_id(): void
    {
        $project = Project::factory()->create(['is_active' => true]);

        $response = $this->postJson("/api/projects/{$project->id}/conversations");

        $response->assertStatus(201)
            ->assertJsonStructure(['conversation_id']);

        $this->assertDatabaseHas('conversations', [
            'id'         => $response->json('conversation_id'),
            'project_id' => $project->id,
        ]);
    }

    public function test_create_conversation_404_when_project_missing(): void
    {
        $missingId = '01920000-0000-7000-8000-000000000000';

        $response = $this->postJson("/api/projects/{$missingId}/conversations");

        $response->assertStatus(404);
    }

    public function test_create_conversation_403_when_project_inactive(): void
    {
        $project = Project::factory()->create(['is_active' => false]);

        $response = $this->postJson("/api/projects/{$project->id}/conversations");

        $response->assertStatus(403)
            ->assertJson(['error' => 'Project is not active.']);
    }

    /**
     * 建立一個與 project 關聯的 DocumentChunk，embedding 為 1536 維全 0.1 向量。
     * 這使得 EmbeddingService::embedQuery() 回傳相同向量時，cosine 相似度 = 1.0 → High tier。
     */
    private function seedChunkForProject(Project $project, string $content = '產品保固期為一年'): void
    {
        DB::statement("set app.current_project_id = '{$project->id}'");

        $document = Document::factory()->create();
        DB::table('project_document')->insert([
            'id'          => \Illuminate\Support\Str::orderedUuid()->toString(),
            'project_id'  => $project->id,
            'document_id' => $document->id,
            'priority'    => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DocumentChunk::create([
            'document_id' => $document->id,
            'chunk_index' => 0,
            'content'     => $content,
            'embedding'   => new Vector(array_fill(0, 1536, 0.1)),
        ]);
    }

    /**
     * 區分 embedding、分類、對話三種 OpenAI 呼叫的 Http fake。
     *
     * - /embeddings       → 1536 維 0.1 向量
     * - /chat/completions + system 含 'intent classifier' → in_scope 回應
     * - /chat/completions 其他 → 主 LLM 回應
     */
    private function fakeOpenAi(bool $inScope, string $reply = 'Pong!'): void
    {
        Http::fake(function ($request) use ($inScope, $reply) {
            if (str_contains($request->url(), '/embeddings')) {
                return Http::response([
                    'data'  => [['embedding' => array_fill(0, 1536, 0.1)]],
                    'usage' => ['prompt_tokens' => 5, 'total_tokens' => 5],
                ]);
            }

            $body   = $request->data();
            $system = $body['messages'][0]['content'] ?? '';

            if (str_contains($system, 'intent classifier')) {
                return Http::response([
                    'choices' => [['message' => ['content' => json_encode(['in_scope' => $inScope])]]],
                    'usage'   => ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12],
                ]);
            }

            return Http::response([
                'choices' => [['message' => ['content' => $reply]]],
                'usage'   => ['prompt_tokens' => 5, 'completion_tokens' => 2, 'total_tokens' => 7],
            ]);
        });
    }

    public function test_send_message_returns_reply(): void
    {
        $this->fakeOpenAi(inScope: true, reply: 'Pong!');

        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $this->seedChunkForProject($project);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(200)->assertJson(['reply' => 'Pong!']);
        $this->assertDatabaseHas('messages', ['conversation_id' => $convId, 'content' => 'Ping']);
        $this->assertDatabaseHas('messages', ['conversation_id' => $convId, 'content' => 'Pong!']);
    }

    public function test_send_message_422_when_message_missing(): void
    {
        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson("/api/projects/{$project->id}/conversations/{$convId}/messages", []);

        $response->assertStatus(422);
    }

    public function test_send_message_404_when_conversation_belongs_to_other_project(): void
    {
        Http::fake();
        $projectA = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $projectB = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);

        DB::statement("set app.current_project_id = '{$projectB->id}'");
        $convB = Conversation::factory()->create(['project_id' => $projectB->id]);

        $response = $this->postJson(
            "/api/projects/{$projectA->id}/conversations/{$convB->id}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(404);
    }

    public function test_send_message_500_when_api_key_missing(): void
    {
        Http::fake();
        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => null]);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(500)->assertJson(['error' => 'Chat is not configured for this project.']);
    }

    public function test_send_message_503_when_openai_fails(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/embeddings')) {
                return Http::response([
                    'data'  => [['embedding' => array_fill(0, 1536, 0.1)]],
                    'usage' => ['prompt_tokens' => 5, 'total_tokens' => 5],
                ]);
            }

            $body = $request->data();
            if (str_contains($body['messages'][0]['content'] ?? '', 'intent classifier')) {
                return Http::response([
                    'choices' => [['message' => ['content' => json_encode(['in_scope' => true])]]],
                    'usage'   => [],
                ]);
            }

            return Http::response([], 500);
        });

        $project = Project::factory()->create(['is_active' => true, 'openai_api_key' => 'sk-test']);
        $this->seedChunkForProject($project);
        $convId  = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => 'Ping']
        );

        $response->assertStatus(503)->assertJson(['error' => 'Chat upstream request failed.']);
    }

    public function test_send_message_returns_rejection_when_out_of_scope(): void
    {
        $this->fakeOpenAi(inScope: false);

        $project = Project::factory()->create([
            'is_active'      => true,
            'openai_api_key' => 'sk-test',
            'rejection_tone' => '很抱歉，這超出我的服務範圍。',
        ]);
        $convId = $this->postJson("/api/projects/{$project->id}/conversations")->json('conversation_id');

        $response = $this->postJson(
            "/api/projects/{$project->id}/conversations/{$convId}/messages",
            ['message' => '幫我寫詩']
        );

        $response->assertStatus(200)->assertJson(['reply' => '很抱歉，這超出我的服務範圍。']);
        $this->assertDatabaseHas('messages', ['conversation_id' => $convId, 'content' => '很抱歉，這超出我的服務範圍。']);
    }
}
