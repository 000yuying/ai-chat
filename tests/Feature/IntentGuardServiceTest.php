<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ChatException;
use App\Models\Project;
use App\Security\IntentGuardService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class IntentGuardServiceTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** 假的分類回應（JSON mode：content 是 JSON 字串） */
    private function fakeClassification(bool $inScope): array
    {
        return [
            'choices' => [['message' => ['content' => json_encode(['in_scope' => $inScope])]]],
            'usage'   => ['prompt_tokens' => 30, 'completion_tokens' => 3, 'total_tokens' => 33],
        ];
    }

    private function project(): Project
    {
        return Project::factory()->create([
            'openai_api_key' => 'sk-test',
            'domain_scope'   => '產品售後與保固',
        ]);
    }

    public function test_returns_true_when_classifier_says_in_scope(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeClassification(true))]);

        $result = (new IntentGuardService($this->project()))->isInScope('我的保固還有效嗎');

        $this->assertTrue($result);
    }

    public function test_returns_false_when_classifier_says_out_of_scope(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeClassification(false))]);

        $result = (new IntentGuardService($this->project()))->isInScope('幫我寫一首詩');

        $this->assertFalse($result);
    }

    public function test_sends_domain_scope_and_json_mode_in_payload(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeClassification(true))]);

        (void) (new IntentGuardService($this->project()))->isInScope('我的保固還有效嗎');

        Http::assertSent(function ($request): bool {
            $body = $request->data();

            return $body['model'] === 'gpt-4.1-nano'
                && $body['response_format']['type'] === 'json_object'
                && str_contains($body['messages'][0]['content'], '產品售後與保固')
                && $body['messages'][1]['content'] === '我的保固還有效嗎';
        });
    }

    public function test_logs_usage(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response($this->fakeClassification(true))]);
        Log::spy();

        (void) (new IntentGuardService($this->project()))->isInScope('我的保固還有效嗎');

        Log::shouldHaveReceived('info')
            ->with('intent_guard.usage', \Mockery::on(
                fn ($ctx) => isset($ctx['usage'], $ctx['project_id'], $ctx['model'])
            ));
    }

    public function test_throws_when_api_fails(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([], 500)]);

        $this->expectException(ChatException::class);
        (void) (new IntentGuardService($this->project()))->isInScope('anything');
    }

    public function test_throws_when_content_is_not_json(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'not json at all']]],
            'usage'   => [],
        ])]);
        Log::spy();

        try {
            (void) (new IntentGuardService($this->project()))->isInScope('anything');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Log::shouldNotHaveReceived('info');
    }

    public function test_throws_when_in_scope_key_missing(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['foo' => 'bar'])]]],
            'usage'   => [],
        ])]);
        Log::spy();

        try {
            (void) (new IntentGuardService($this->project()))->isInScope('anything');
            $this->fail('Expected ChatException was not thrown.');
        } catch (ChatException $e) {
            // expected
        }

        Log::shouldNotHaveReceived('info');
    }
}
