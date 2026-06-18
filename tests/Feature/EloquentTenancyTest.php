<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Project;
use App\Tenancy\ProjectContext;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class EloquentTenancyTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_global_scope_filters_by_current_project(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $context = app(ProjectContext::class);

        $context->setProject($a);
        Conversation::factory()->create();
        $context->setProject($b);
        Conversation::factory()->create();

        // 情境 = B
        $this->assertSame(1, Conversation::query()->count());
        // 切回 A
        $context->setProject($a);
        $this->assertSame(1, Conversation::query()->count());
    }

    public function test_project_id_is_auto_filled_from_context(): void
    {
        $a = Project::factory()->create();
        $context = app(ProjectContext::class);
        $context->setProject($a);

        $conversation = Conversation::factory()->create();

        $this->assertSame($a->id, $conversation->project_id);
    }

    public function test_message_role_and_usage_casts(): void
    {
        $a = Project::factory()->create();
        app(ProjectContext::class)->setProject($a);
        $conversation = Conversation::factory()->create();

        $message = Message::factory()->for($conversation)->create([
            'role' => MessageRole::Assistant,
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
        ]);

        $fresh = $message->fresh();
        $this->assertInstanceOf(MessageRole::class, $fresh->role);
        $this->assertSame(MessageRole::Assistant, $fresh->role);
        $this->assertIsArray($fresh->usage);
        $this->assertSame(15, $fresh->usage['total_tokens']);
    }
}
