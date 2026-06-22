<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

    /** 區分分類呼叫與對話呼叫的 Http fake */
    private function fakeOpenAi(bool $inScope, string $reply = 'Pong!'): void
    {
        Http::fake(function ($request) use ($inScope, $reply) {
            $body = $request->data();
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

        // 在 project B 底下建立對話
        DB::statement("set app.current_project_id = '{$projectB->id}'");
        $convB = Conversation::factory()->create(['project_id' => $projectB->id]);

        // 以 project A 的路徑存取 project B 的對話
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
