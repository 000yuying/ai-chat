<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\GlobalRedlineMiddleware;
use App\Security\RedlineService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

class GlobalRedlineMiddlewareTest extends TestCase
{
    private function makeMiddleware(bool $checkResult): GlobalRedlineMiddleware
    {
        $service = $this->createMock(RedlineService::class);
        $service->method('check')->willReturn($checkResult);

        return new GlobalRedlineMiddleware($service);
    }

    public function test_blocks_request_when_redline_triggered(): void
    {
        $middleware = $this->makeMiddleware(true);
        $request    = Request::create('/api/chat', 'POST', ['message' => 'bad text']);

        $response = $middleware->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            '{"error":"Request blocked by content policy."}',
            $response->getContent(),
        );
    }

    public function test_passes_request_when_no_redline_triggered(): void
    {
        $middleware = $this->makeMiddleware(false);
        $request    = Request::create('/api/chat', 'POST', ['message' => 'safe text']);

        $response = $middleware->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_passes_request_when_message_is_missing(): void
    {
        $service = $this->createMock(RedlineService::class);
        $service->expects($this->never())->method('check');
        $middleware = new GlobalRedlineMiddleware($service);

        $request  = Request::create('/api/chat', 'POST', []);
        $response = $middleware->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_passes_request_when_message_is_empty_string(): void
    {
        $service = $this->createMock(RedlineService::class);
        $service->expects($this->never())->method('check');
        $middleware = new GlobalRedlineMiddleware($service);

        $request  = Request::create('/api/chat', 'POST', ['message' => '']);
        $response = $middleware->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(200, $response->getStatusCode());
    }
}
