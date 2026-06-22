<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Chat\ChatService;
use App\Enums\MessageRole;
use App\Exceptions\ChatException;
use App\Models\Conversation;
use App\Models\Project;
use App\Tenancy\ProjectContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ChatServiceTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** 假的 OpenAI chat completions 回應 */
    private function fakeChatResponse(string $content = 'Hello there!'): array
    {
        return [
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
            'usage'   => ['prompt_tokens' => 12, 'completion_tokens' => 8, 'total_tokens' => 20],
        ];
    }

    /** 建立 project + conversation，並設定 RLS GUC 使後續查詢可見 */
    private function makeConversation(array $projectAttrs = []): array
    {
        $project = Project::factory()->create(array_merge([
            'openai_api_key' => 'sk-test',
            'constitution'   => 'You are a helpful assistant.',
        ], $projectAttrs));

        app(ProjectContext::class)->setProject($project);
        $conversation = Conversation::factory()->create(['project_id' => $project->id]);

        return [$project, $conversation];
    }

    public function test_send_returns_assistant_reply(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse('Hi, how can I help?'))]);
        [$project, $conversation] = $this->makeConversation();

        $reply = (new ChatService($project))->send($conversation, 'Hello');

        $this->assertSame('Hi, how can I help?', $reply);
    }

    public function test_send_persists_user_and_assistant_messages(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        (void) (new ChatService($project))->send($conversation, 'Hello');

        $messages = $conversation->messages()->orderBy('created_at')->get();
        $this->assertCount(2, $messages);
        $this->assertSame(MessageRole::User, $messages[0]->role);
        $this->assertSame('Hello', $messages[0]->content);
        $this->assertSame(MessageRole::Assistant, $messages[1]->role);
        $this->assertSame('Hello there!', $messages[1]->content);
    }

    public function test_send_records_usage_on_assistant_message(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        (void) (new ChatService($project))->send($conversation, 'Hello');

        $assistant = $conversation->messages()->where('role', MessageRole::Assistant->value)->first();
        $this->assertSame(20, $assistant->usage['total_tokens']);
    }

    public function test_send_sends_system_constitution_and_user_message(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        [$project, $conversation] = $this->makeConversation();

        (void) (new ChatService($project))->send($conversation, 'Hello');

        Http::assertSent(function ($request): bool {
            $body = $request->data();

            return $body['model'] === 'gpt-4o-mini'
                && $body['messages'][0]['role'] === 'system'
                && $body['messages'][0]['content'] === 'You are a helpful assistant.'
                && $body['messages'][1]['role'] === 'user'
                && $body['messages'][1]['content'] === 'Hello';
        });
    }

    public function test_send_logs_usage(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
        Log::spy();
        [$project, $conversation] = $this->makeConversation();

        (void) (new ChatService($project))->send($conversation, 'Hello');

        Log::shouldHaveReceived('info')
            ->with('chat.usage', \Mockery::on(
                fn ($ctx) => isset($ctx['usage'], $ctx['project_id'], $ctx['model'])
            ));
    }

    public function test_send_throws_when_api_key_missing(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation(['openai_api_key' => null]);

        try {
            (void) (new ChatService($project))->send($conversation, 'Hello');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Http::assertNothingSent();
    }

    public function test_send_throws_when_constitution_empty(): void
    {
        Http::fake();
        [$project, $conversation] = $this->makeConversation(['constitution' => '']);

        try {
            (void) (new ChatService($project))->send($conversation, 'Hello');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Http::assertNothingSent();
    }

    public function test_send_throws_when_openai_request_fails(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([], 500)]);
        [$project, $conversation] = $this->makeConversation();

        $this->expectException(ChatException::class);
        (void) (new ChatService($project))->send($conversation, 'Hello');
    }

    public function test_send_throws_when_response_has_no_choices(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response(['usage' => []], 200)]);
        [$project, $conversation] = $this->makeConversation();

        $this->expectException(ChatException::class);
        (void) (new ChatService($project))->send($conversation, 'Hello');
    }
}
