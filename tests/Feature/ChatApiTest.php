<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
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
}
