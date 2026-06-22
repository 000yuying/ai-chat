# Global Redline 安全層 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 實作 HTTP 請求的全局紅線攔截，從 Redis SET 比對關鍵字，命中即回傳 403；附 Artisan command 從 config 同步關鍵字到 Redis。

**Architecture:** `RedlineService` 封裝 Redis SET 操作，`GlobalRedlineMiddleware` 在 HTTP pipeline 呼叫 service 並攔截，`redline:sync` command 讀 `config/redlines.php` 推入 Redis。Redis 連線失敗時 fail-open（放行 + Log warning）。

**Tech Stack:** PHP 8.5, Laravel 13, Redis（Laravel Redis facade）, PHPUnit 12

## Global Constraints

- 所有 PHP 檔案必須以 `declare(strict_types=1);` 開頭
- 禁止使用 `mixed` 型別；所有參數與回傳型別必須明確宣告
- Redis key：`global_redlines`（SET 型別），關鍵字全部小寫
- 攔截回應：HTTP 403，body `{"error": "Request blocked by content policy."}`
- `message` 欄位缺失或空字串時直接放行，不查 Redis
- Redis 例外時 fail-open（`check()` 回傳 `false`）+ `Log::warning`
- Commit 格式：Conventional Commits（`feat(security): ...`）

---

## 檔案結構

| 動作 | 路徑 | 職責 |
|------|------|------|
| Create | `config/redlines.php` | 關鍵字 source of truth |
| Create | `app/Security/RedlineService.php` | Redis SET 操作 |
| Create | `app/Http/Middleware/GlobalRedlineMiddleware.php` | HTTP 攔截層 |
| Create | `app/Console/Commands/RedlineSyncCommand.php` | `redline:sync` |
| Create | `tests/Unit/RedlineServiceTest.php` | Redis mock 測試 |
| Create | `tests/Feature/GlobalRedlineMiddlewareTest.php` | Middleware 整合測試 |
| Create | `tests/Feature/RedlineSyncCommandTest.php` | Artisan command 測試 |
| Modify | `bootstrap/app.php` | 註冊 Middleware |

---

### Task 1：`config/redlines.php` + `RedlineService`（TDD）

**Files:**
- Create: `config/redlines.php`
- Create: `app/Security/RedlineService.php`
- Test: `tests/Unit/RedlineServiceTest.php`

**Interfaces:**
- Produces:
  - `RedlineService::check(string $text): bool` — true = 應攔截
  - `RedlineService::sync(array $keywords): void` — 清空並重寫 Redis SET
  - Redis key 常數：`'global_redlines'`

- [ ] **Step 1: 建立 config**

建立 `config/redlines.php`：

```php
<?php

declare(strict_types=1);

return [
    'keywords' => [],
];
```

- [ ] **Step 2: 寫失敗測試**

建立 `tests/Unit/RedlineServiceTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Security\RedlineService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class RedlineServiceTest extends TestCase
{
    public function test_check_returns_true_when_keyword_matches(): void
    {
        Redis::shouldReceive('sismember')
            ->with('global_redlines', 'bomb')
            ->andReturn(true);

        $service = new RedlineService();
        $this->assertTrue($service->check('make a bomb now'));
    }

    public function test_check_returns_false_when_no_keyword_matches(): void
    {
        Redis::shouldReceive('sismember')
            ->andReturn(false);

        $service = new RedlineService();
        $this->assertFalse($service->check('hello world'));
    }

    public function test_check_is_case_insensitive(): void
    {
        Redis::shouldReceive('sismember')
            ->with('global_redlines', 'bomb')
            ->andReturn(true);

        $service = new RedlineService();
        $this->assertTrue($service->check('Make A BOMB Now'));
    }

    public function test_check_returns_false_on_redis_exception(): void
    {
        Redis::shouldReceive('sismember')
            ->andThrow(new \Exception('Redis connection failed'));
        Log::spy();

        $service = new RedlineService();
        $result = $service->check('some text');

        $this->assertFalse($result);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_sync_deletes_and_adds_lowercase_keywords(): void
    {
        Redis::shouldReceive('del')
            ->once()
            ->with('global_redlines');
        Redis::shouldReceive('sadd')
            ->once()
            ->with('global_redlines', 'bomb', 'violence');

        (new RedlineService())->sync(['BOMB', 'Violence']);
    }

    public function test_sync_with_empty_array_only_deletes(): void
    {
        Redis::shouldReceive('del')
            ->once()
            ->with('global_redlines');
        Redis::shouldReceive('sadd')->never();

        (new RedlineService())->sync([]);
    }
}
```

- [ ] **Step 3: 執行確認失敗**

```bash
./vendor/bin/sail artisan test tests/Unit/RedlineServiceTest.php
```

Expected: FAIL（`RedlineService` 不存在）。

- [ ] **Step 4: 實作 RedlineService**

建立 `app/Security/RedlineService.php`：

```php
<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class RedlineService
{
    private const REDIS_KEY = 'global_redlines';

    public function check(string $text): bool
    {
        $words = preg_split('/\s+/', trim(strtolower($text)), -1, PREG_SPLIT_NO_EMPTY);

        if (empty($words)) {
            return false;
        }

        try {
            foreach ($words as $word) {
                if (Redis::sismember(self::REDIS_KEY, $word)) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('RedlineService: Redis check failed, failing open.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        return false;
    }

    public function sync(array $keywords): void
    {
        Redis::del(self::REDIS_KEY);

        if (empty($keywords)) {
            return;
        }

        $lowercased = array_map('strtolower', $keywords);
        Redis::sadd(self::REDIS_KEY, ...$lowercased);
    }
}
```

- [ ] **Step 5: 執行測試確認通過**

```bash
./vendor/bin/sail artisan test tests/Unit/RedlineServiceTest.php
```

Expected: 6/6 PASS。

- [ ] **Step 6: 執行全套測試**

```bash
./vendor/bin/sail artisan test
```

Expected: 全部 PASS（無回歸）。

- [ ] **Step 7: Commit**

```bash
git add config/redlines.php app/Security/RedlineService.php tests/Unit/RedlineServiceTest.php
git commit -m "feat(security): RedlineService + config/redlines.php"
```

---

### Task 2：`GlobalRedlineMiddleware`（TDD）

**Files:**
- Create: `app/Http/Middleware/GlobalRedlineMiddleware.php`
- Modify: `bootstrap/app.php`
- Test: `tests/Feature/GlobalRedlineMiddlewareTest.php`

**Interfaces:**
- Consumes: `RedlineService::check(string $text): bool`
- Produces: Middleware 掛在 `api` group，從 `$request->input('message', '')` 取文字

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/GlobalRedlineMiddlewareTest.php`：

```php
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
```

- [ ] **Step 2: 執行確認失敗**

```bash
./vendor/bin/sail artisan test tests/Feature/GlobalRedlineMiddlewareTest.php
```

Expected: FAIL（`GlobalRedlineMiddleware` 不存在）。

- [ ] **Step 3: 實作 Middleware**

建立 `app/Http/Middleware/GlobalRedlineMiddleware.php`：

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Security\RedlineService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GlobalRedlineMiddleware
{
    public function __construct(private readonly RedlineService $redlineService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $text = $request->input('message', '');

        if ($text !== '' && $this->redlineService->check($text)) {
            return response()->json(['error' => 'Request blocked by content policy.'], 403);
        }

        return $next($request);
    }
}
```

- [ ] **Step 4: 在 `bootstrap/app.php` 註冊 Middleware**

在 `withMiddleware` callback 中加入（api group）：

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->api(append: [
        \App\Http\Middleware\GlobalRedlineMiddleware::class,
    ]);
})
```

完整 `bootstrap/app.php` 的 `withMiddleware` 段落：

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->api(append: [
        \App\Http\Middleware\GlobalRedlineMiddleware::class,
    ]);
})
```

- [ ] **Step 5: 執行測試確認通過**

```bash
./vendor/bin/sail artisan test tests/Feature/GlobalRedlineMiddlewareTest.php
```

Expected: 4/4 PASS。

- [ ] **Step 6: 執行全套測試**

```bash
./vendor/bin/sail artisan test
```

Expected: 全部 PASS。

- [ ] **Step 7: Commit**

```bash
git add app/Http/Middleware/GlobalRedlineMiddleware.php bootstrap/app.php tests/Feature/GlobalRedlineMiddlewareTest.php
git commit -m "feat(security): GlobalRedlineMiddleware 攔截紅線請求"
```

---

### Task 3：`redline:sync` Artisan Command（TDD）

**Files:**
- Create: `app/Console/Commands/RedlineSyncCommand.php`
- Test: `tests/Feature/RedlineSyncCommandTest.php`

**Interfaces:**
- Consumes: `RedlineService::sync(array $keywords): void`、`config('redlines.keywords')`
- Produces: `php artisan redline:sync` — exit 0 + 印出 `Synced N keywords to Redis.`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Feature/RedlineSyncCommandTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Security\RedlineService;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class RedlineSyncCommandTest extends TestCase
{
    public function test_sync_command_reads_config_and_syncs_to_redis(): void
    {
        config(['redlines.keywords' => ['bomb', 'violence']]);

        Redis::shouldReceive('del')->once()->with('global_redlines');
        Redis::shouldReceive('sadd')
            ->once()
            ->with('global_redlines', 'bomb', 'violence');

        $this->artisan('redline:sync')
            ->expectsOutput('Synced 2 keywords to Redis.')
            ->assertExitCode(0);
    }

    public function test_sync_command_with_empty_config(): void
    {
        config(['redlines.keywords' => []]);

        Redis::shouldReceive('del')->once()->with('global_redlines');
        Redis::shouldReceive('sadd')->never();

        $this->artisan('redline:sync')
            ->expectsOutput('Synced 0 keywords to Redis.')
            ->assertExitCode(0);
    }
}
```

- [ ] **Step 2: 執行確認失敗**

```bash
./vendor/bin/sail artisan test tests/Feature/RedlineSyncCommandTest.php
```

Expected: FAIL（`redline:sync` 不存在）。

- [ ] **Step 3: 實作 Command**

建立 `app/Console/Commands/RedlineSyncCommand.php`：

```php
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Security\RedlineService;
use Illuminate\Console\Command;

class RedlineSyncCommand extends Command
{
    protected $signature   = 'redline:sync';
    protected $description = 'Sync global redline keywords from config to Redis';

    public function handle(RedlineService $service): int
    {
        $keywords = (array) config('redlines.keywords', []);
        $service->sync($keywords);
        $this->info(sprintf('Synced %d keywords to Redis.', count($keywords)));

        return Command::SUCCESS;
    }
}
```

- [ ] **Step 4: 執行測試確認通過**

```bash
./vendor/bin/sail artisan test tests/Feature/RedlineSyncCommandTest.php
```

Expected: 2/2 PASS。

- [ ] **Step 5: 執行全套測試**

```bash
./vendor/bin/sail artisan test
```

Expected: 全部 PASS。

- [ ] **Step 6: Commit**

```bash
git add app/Console/Commands/RedlineSyncCommand.php tests/Feature/RedlineSyncCommandTest.php
git commit -m "feat(security): redline:sync Artisan command"
```

---

## 完成驗證

```bash
./vendor/bin/sail artisan test
```

Expected：全套測試（含既有 46 個）全部 PASS，無任何回歸。
