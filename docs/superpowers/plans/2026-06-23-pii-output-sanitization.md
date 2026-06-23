# PII 遮蔽 + Output Sanitization Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 新增 `PiiMaskingService`（用戶訊息遮蔽 PII）與 `OutputSanitizerService`（LLM 回應攔截系統指令洩漏與惡意程式碼），並整合至 `ChatService::send()`。

**Architecture:** 兩個 `final class` Service 放在 `app/Security/`，以可選建構子參數注入 `ChatService`（與現有 `IntentGuardService`、`EmbeddingService` 同模式）。PII 遮蔽在 `$userMessage` 進入所有後續操作前執行；Output sanitization 在 OpenAI 回應後、持久化前執行。

**Tech Stack:** PHP 8.5 + Laravel 13；PHPUnit；`./vendor/bin/sail artisan test`（容器內）。

## Global Constraints

- `declare(strict_types=1);` 開頭所有 PHP 檔案
- 全面強制宣告參數與回傳型別，禁止使用 `mixed`
- `final class`（兩個新 Service）
- `#[\NoDiscard]` 標註關鍵回傳值
- 測試用 `Tests\Concerns\RefreshDatabaseForOwner` trait（Feature tests）
- Conventional Commits 格式（`feat(security):`, `test(security):` 等）
- YAGNI：不做 per-project 可設定 PII 類型、不做 DB 管理的關鍵字清單

---

## File Map

| 動作 | 檔案 | 職責 |
|------|------|------|
| Create | `app/Security/PiiMaskingService.php` | PII regex 遮蔽（6 類型） |
| Create | `app/Security/OutputSanitizerService.php` | 輸出安全檢查（anchor leak + 惡意關鍵字） |
| Modify | `app/Chat/ChatService.php` | 注入兩個 service + send() 整合 |
| Create | `tests/Unit/PiiMaskingServiceTest.php` | 6 個 PII boundary 測試 |
| Create | `tests/Unit/OutputSanitizerServiceTest.php` | 4 個 sanitizer 測試 |
| Modify | `tests/Feature/ChatServiceTest.php` | 4 個新整合測試 |

---

## Task 1: PiiMaskingService

**Files:**
- Create: `app/Security/PiiMaskingService.php`
- Test: `tests/Unit/PiiMaskingServiceTest.php`

**Interfaces:**
- Produces: `PiiMaskingService::mask(string $text): string` — 回傳 PII 替換後的字串，原文若無 PII 則不變

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Unit/PiiMaskingServiceTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Security\PiiMaskingService;
use Tests\TestCase;

class PiiMaskingServiceTest extends TestCase
{
    private PiiMaskingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PiiMaskingService();
    }

    public function test_masks_taiwan_id_number(): void
    {
        $this->assertSame(
            '我的身分證是 [身分證]',
            $this->service->mask('我的身分證是 A123456789'),
        );
    }

    public function test_masks_mobile_number(): void
    {
        $this->assertSame(
            '電話 [手機] 請聯絡',
            $this->service->mask('電話 0912345678 請聯絡'),
        );
    }

    public function test_masks_credit_card(): void
    {
        $this->assertSame(
            '卡號 [信用卡]',
            $this->service->mask('卡號 1234 5678 9012 3456'),
        );
    }

    public function test_masks_email(): void
    {
        $this->assertSame(
            '信箱 [Email] 請回覆',
            $this->service->mask('信箱 user@example.com 請回覆'),
        );
    }

    public function test_masks_birthday(): void
    {
        $this->assertSame(
            '生日 [生日]',
            $this->service->mask('生日 1990-01-15'),
        );
    }

    public function test_masks_passport_number(): void
    {
        $this->assertSame(
            '護照 [護照]',
            $this->service->mask('護照 AB1234567'),
        );
    }

    public function test_text_without_pii_passes_through_unchanged(): void
    {
        $text = '這段文字沒有任何敏感資訊。';
        $this->assertSame($text, $this->service->mask($text));
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
./vendor/bin/sail artisan test tests/Unit/PiiMaskingServiceTest.php
```

預期：FAIL（`PiiMaskingService` 不存在）

- [ ] **Step 3: 建立 PiiMaskingService**

建立 `app/Security/PiiMaskingService.php`：

```php
<?php

declare(strict_types=1);

namespace App\Security;

final class PiiMaskingService
{
    /** @var array<string, string> */
    private const PATTERNS = [
        '/[A-Z][12]\d{8}/'                                            => '[身分證]',
        '/09\d{8}/'                                                    => '[手機]',
        '/\d{4}[- ]?\d{4}[- ]?\d{4}[- ]?\d{4}/'                      => '[信用卡]',
        '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/'        => '[Email]',
        '/\d{4}[-\/]\d{2}[-\/]\d{2}/'                                 => '[生日]',
        '/[A-Z]{1,2}\d{7,9}/'                                         => '[護照]',
    ];

    #[\NoDiscard]
    public function mask(string $text): string
    {
        return preg_replace(
            array_keys(self::PATTERNS),
            array_values(self::PATTERNS),
            $text,
        ) ?? $text;
    }
}
```

- [ ] **Step 4: 確認測試通過**

```bash
./vendor/bin/sail artisan test tests/Unit/PiiMaskingServiceTest.php
```

預期：7 tests, 7 passed

- [ ] **Step 5: 全套回歸**

```bash
./vendor/bin/sail artisan test
```

預期：115 + 7 = 122 tests 全數通過

- [ ] **Step 6: 提交**

```bash
git add app/Security/PiiMaskingService.php tests/Unit/PiiMaskingServiceTest.php
git commit -m "feat(security): PiiMaskingService 六類 PII regex 遮蔽"
```

---

## Task 2: OutputSanitizerService

**Files:**
- Create: `app/Security/OutputSanitizerService.php`
- Test: `tests/Unit/OutputSanitizerServiceTest.php`

**Interfaces:**
- Consumes（既有）: `App\Security\IdentityAnchor::HEAD` 與 `IdentityAnchor::TAIL`（string 常數）
- Produces: `OutputSanitizerService::check(string $response): ?string` — 通過回傳原文，觸發回傳 `null`

- [ ] **Step 1: 寫失敗測試**

建立 `tests/Unit/OutputSanitizerServiceTest.php`：

```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Security\IdentityAnchor;
use App\Security\OutputSanitizerService;
use Tests\TestCase;

class OutputSanitizerServiceTest extends TestCase
{
    private OutputSanitizerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new OutputSanitizerService();
    }

    public function test_clean_response_passes_through(): void
    {
        $response = '這是一個正常的回應，沒有任何問題。';
        $this->assertSame($response, $this->service->check($response));
    }

    public function test_blocks_script_tag(): void
    {
        $this->assertNull(
            $this->service->check('<script>alert(1)</script>'),
        );
    }

    public function test_blocks_identity_anchor_leak(): void
    {
        $leaked = mb_substr(IdentityAnchor::HEAD, 0, 30) . ' 洩漏了系統指令';
        $this->assertNull($this->service->check($leaked));
    }

    public function test_blocks_eval_keyword(): void
    {
        $this->assertNull(
            $this->service->check('請執行：eval(base64_decode("bWFsd2FyZQ=="))'),
        );
    }

    public function test_blocks_exec_keyword(): void
    {
        $this->assertNull(
            $this->service->check('exec("rm -rf /")'),
        );
    }
}
```

- [ ] **Step 2: 確認測試失敗**

```bash
./vendor/bin/sail artisan test tests/Unit/OutputSanitizerServiceTest.php
```

預期：FAIL（`OutputSanitizerService` 不存在）

- [ ] **Step 3: 建立 OutputSanitizerService**

建立 `app/Security/OutputSanitizerService.php`：

```php
<?php

declare(strict_types=1);

namespace App\Security;

final class OutputSanitizerService
{
    private const MALICIOUS_KEYWORDS = [
        '<script',
        '</script>',
        'eval(',
        'exec(',
        'system(',
        'passthru(',
        'base64_decode(',
    ];

    #[\NoDiscard]
    public function check(string $response): ?string
    {
        $headSnippet = mb_substr(IdentityAnchor::HEAD, 0, 30);
        $tailSnippet = mb_substr(IdentityAnchor::TAIL, 0, 30);

        if (str_contains($response, $headSnippet) || str_contains($response, $tailSnippet)) {
            return null;
        }

        $lower = mb_strtolower($response);

        foreach (self::MALICIOUS_KEYWORDS as $keyword) {
            if (str_contains($lower, mb_strtolower($keyword))) {
                return null;
            }
        }

        return $response;
    }
}
```

- [ ] **Step 4: 確認測試通過**

```bash
./vendor/bin/sail artisan test tests/Unit/OutputSanitizerServiceTest.php
```

預期：5 tests, 5 passed

- [ ] **Step 5: 全套回歸**

```bash
./vendor/bin/sail artisan test
```

預期：122 + 5 = 127 tests 全數通過

- [ ] **Step 6: 提交**

```bash
git add app/Security/OutputSanitizerService.php tests/Unit/OutputSanitizerServiceTest.php
git commit -m "feat(security): OutputSanitizerService anchor leak + 惡意關鍵字攔截"
```

---

## Task 3: ChatService 整合

**Files:**
- Modify: `app/Chat/ChatService.php`
- Modify: `tests/Feature/ChatServiceTest.php`

**Interfaces:**
- Consumes（Task 1）: `PiiMaskingService::mask(string): string`
- Consumes（Task 2）: `OutputSanitizerService::check(string): ?string`
- 既有 `ChatService` constructor：`(Project, ?IntentGuardService, ?EmbeddingService, ?RetrievalService)`
- 既有 `send()` 流程：guard check → embed → retrieve → tier → buildMessages → OpenAI → persist

PII 套用點：`send()` 第一行（所有後續操作含 DB persist 都用遮蔽後訊息）
Output 套用點：`$reply = $data['choices'][0]['message']['content']` 取得後，持久化前

- [ ] **Step 1: 寫失敗測試**

在 `tests/Feature/ChatServiceTest.php` 末尾（類別結尾 `}` 前）加入以下 4 個測試：

```php
public function test_send_masks_pii_before_openai(): void
{
    Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
    [$project, $conversation] = $this->makeConversation();

    $pii = $this->createMock(\App\Security\PiiMaskingService::class);
    $pii->expects($this->once())
        ->method('mask')
        ->with('我的身分證 A123456789')
        ->willReturn('我的身分證 [身分證]');

    $service = new \App\Chat\ChatService(
        $project,
        $this->inScopeGuard(),
        $this->mockEmbedding(),
        $this->highScoreRetrieval(),
        $pii,
    );

    $service->send($conversation, '我的身分證 A123456789');

    Http::assertSent(function ($request): bool {
        $messages = $request->data()['messages'] ?? [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'user') {
                return str_contains($msg['content'], '[身分證]')
                    && ! str_contains($msg['content'], 'A123456789');
            }
        }
        return false;
    });
}

public function test_send_masks_email_before_openai(): void
{
    Http::fake(['https://api.openai.com/*' => Http::response($this->fakeChatResponse())]);
    [$project, $conversation] = $this->makeConversation();

    $pii = $this->createMock(\App\Security\PiiMaskingService::class);
    $pii->expects($this->once())
        ->method('mask')
        ->with('聯絡 user@example.com 謝謝')
        ->willReturn('聯絡 [Email] 謝謝');

    $service = new \App\Chat\ChatService(
        $project,
        $this->inScopeGuard(),
        $this->mockEmbedding(),
        $this->highScoreRetrieval(),
        $pii,
    );

    $service->send($conversation, '聯絡 user@example.com 謝謝');

    Http::assertSent(function ($request): bool {
        $messages = $request->data()['messages'] ?? [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'user') {
                return str_contains($msg['content'], '[Email]')
                    && ! str_contains($msg['content'], 'user@example.com');
            }
        }
        return false;
    });
}

public function test_output_sanitizer_blocks_script_tag(): void
{
    Http::fake(['https://api.openai.com/*' => Http::response(
        $this->fakeChatResponse('<script>alert(1)</script>')
    )]);
    [$project, $conversation] = $this->makeConversation();

    $sanitizer = new \App\Security\OutputSanitizerService();

    $service = new \App\Chat\ChatService(
        $project,
        $this->inScopeGuard(),
        $this->mockEmbedding(),
        $this->highScoreRetrieval(),
        null,
        $sanitizer,
    );

    $reply = $service->send($conversation, 'Hello');

    $this->assertSame((string) $project->rejection_tone, $reply);
}

public function test_output_sanitizer_blocks_anchor_leak(): void
{
    $leaked = mb_substr(\App\Security\IdentityAnchor::HEAD, 0, 30) . ' injected';
    Http::fake(['https://api.openai.com/*' => Http::response(
        $this->fakeChatResponse($leaked)
    )]);
    [$project, $conversation] = $this->makeConversation();

    $sanitizer = new \App\Security\OutputSanitizerService();

    $service = new \App\Chat\ChatService(
        $project,
        $this->inScopeGuard(),
        $this->mockEmbedding(),
        $this->highScoreRetrieval(),
        null,
        $sanitizer,
    );

    $reply = $service->send($conversation, 'Hello');

    $this->assertSame((string) $project->rejection_tone, $reply);
}
```

**注意：** 需要確認 `fakeChatResponse()` helper 接受一個可選的 `string $content` 參數。在 `ChatServiceTest.php` 中找到它，確認其簽名。若它已接受參數（如 `fakeChatResponse(string $content = 'Test reply')`），直接使用；若不接受，在 helper 加上 `string $content = 'Test reply'` 參數。

- [ ] **Step 2: 確認測試失敗**

```bash
./vendor/bin/sail artisan test tests/Feature/ChatServiceTest.php --filter="test_send_masks|test_output_sanitizer"
```

預期：4 FAIL（`ChatService` constructor 不接受第 5、6 個參數）

- [ ] **Step 3: 更新 ChatService**

**3a. 在 `use` 區塊加入兩個 import（與其他 `App\Security\*` import 對齊）：**

```php
use App\Security\OutputSanitizerService;
use App\Security\PiiMaskingService;
```

**3b. 更新 constructor（在 `?RetrievalService $retrieval = null,` 後加入兩個參數）：**

```php
public function __construct(
    private readonly Project $project,
    private readonly ?IntentGuardService $intentGuard = null,
    private readonly ?EmbeddingService $embedding = null,
    private readonly ?RetrievalService $retrieval = null,
    private readonly ?PiiMaskingService $piiMasking = null,
    private readonly ?OutputSanitizerService $outputSanitizer = null,
) {}
```

**3c. 在 `send()` 的第一行（config 檢查之後、`$guard = ...` 之前）加入 PII 遮蔽：**

```php
$piiService  = $this->piiMasking ?? new PiiMaskingService();
$userMessage = $piiService->mask($userMessage);
```

**3d. 在 `send()` 中，取得 `$reply` 後（`$reply = (string) $data['choices'][0]['message']['content'];` 之後）、持久化前加入 output 檢查：**

```php
$sanitizer = $this->outputSanitizer ?? new OutputSanitizerService();
$sanitized = $sanitizer->check($reply);

if ($sanitized === null) {
    Log::warning('chat.output_sanitized', ['project_id' => $this->project->id]);
    $reply = (string) $this->project->rejection_tone;
} else {
    $reply = $sanitized;
}
```

接著原有的 `$conversation->messages()->create([...])` 持久化 `$reply`（已正確）。

- [ ] **Step 4: 確認新測試通過**

```bash
./vendor/bin/sail artisan test tests/Feature/ChatServiceTest.php --filter="test_send_masks|test_output_sanitizer"
```

預期：4 tests, 4 passed

- [ ] **Step 5: 全套回歸**

```bash
./vendor/bin/sail artisan test
```

預期：127 + 4 = 131 tests 全數通過

- [ ] **Step 6: 提交**

```bash
git add app/Chat/ChatService.php tests/Feature/ChatServiceTest.php
git commit -m "feat(security): ChatService 整合 PiiMaskingService + OutputSanitizerService"
```
