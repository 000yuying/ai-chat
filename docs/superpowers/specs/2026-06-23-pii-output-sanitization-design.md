# PII 遮蔽 + Output Sanitization 設計

**日期：** 2026-06-23
**狀態：** 已確認，待實作
**參考：** ADR 0003 / docs/specs/04_Security_Hardening.md

## 背景

ADR 0003 定義三層 AI 安全防禦，Section 4 要求：
1. **PII 遮蔽**：用戶訊息發往外部 LLM 前自動替換敏感資訊
2. **Output Sanitization**：LLM 回應返回前偵測系統提示詞洩漏與惡意程式碼

兩者均作為獨立 Service 注入 `ChatService`，與現有 `EmbeddingService`、`IntentGuardService` 模式一致。

## 決策摘要

| 項目 | 決定 |
|------|------|
| 架構 | 兩個獨立 Service（`PiiMaskingService` + `OutputSanitizerService`） |
| PII 套用點 | `send()` 中 `$userMessage` 持久化前（DB + OpenAI payload 均為遮蔽版） |
| Output 套用點 | OpenAI 回應後、持久化前；觸發則改回傳 `rejection_tone` |
| PII 範疇 | 身分證、手機、信用卡、Email、生日、護照（6 類型） |
| Output 攔截 | 系統提示詞洩漏 + 惡意程式碼關鍵字（case-insensitive） |

## PII 遮蔽層

### PII 模式表

| 類型 | Regex Pattern | 佔位符 |
|------|--------------|--------|
| 台灣身分證 | `[A-Z][12]\d{8}` | `[身分證]` |
| 手機號 | `09\d{8}` | `[手機]` |
| 信用卡 | `\d{4}[- ]?\d{4}[- ]?\d{4}[- ]?\d{4}` | `[信用卡]` |
| Email | `[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}` | `[Email]` |
| 生日 | `\d{4}[-\/]\d{2}[-\/]\d{2}` | `[生日]` |
| 護照號 | `[A-Z]{1,2}\d{7,9}` | `[護照]` |

### `PiiMaskingService`

```php
// app/Security/PiiMaskingService.php
declare(strict_types=1);
namespace App\Security;

final class PiiMaskingService
{
    /** @var array<string, string> */
    private const PATTERNS = [
        '/[A-Z][12]\d{8}/'                                              => '[身分證]',
        '/09\d{8}/'                                                      => '[手機]',
        '/\d{4}[- ]?\d{4}[- ]?\d{4}[- ]?\d{4}/'                        => '[信用卡]',
        '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/'          => '[Email]',
        '/\d{4}[-\/]\d{2}[-\/]\d{2}/'                                   => '[生日]',
        '/[A-Z]{1,2}\d{7,9}/'                                           => '[護照]',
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

### 套用點

`ChatService::send()` 中，`$userMessage` mask 後再用於所有後續操作（IntentGuard、DB persist、OpenAI payload）：

```php
$piiService = $this->piiMasking ?? new PiiMaskingService();
$userMessage = $piiService->mask($userMessage);
```

## Output Sanitization 層

### `OutputSanitizerService`

```php
// app/Security/OutputSanitizerService.php
declare(strict_types=1);
namespace App\Security;

use App\Security\IdentityAnchor;

final class OutputSanitizerService
{
    private const MALICIOUS_KEYWORDS = [
        '<script', '</script>', 'eval(', 'exec(', 'system(', 'passthru(', 'base64_decode(',
    ];

    #[\NoDiscard]
    public function check(string $response): ?string
    {
        // 1. 系統提示詞洩漏
        $headSnippet = mb_substr(IdentityAnchor::HEAD, 0, 30);
        $tailSnippet = mb_substr(IdentityAnchor::TAIL, 0, 30);

        if (str_contains($response, $headSnippet) || str_contains($response, $tailSnippet)) {
            return null;
        }

        // 2. 惡意程式碼關鍵字（case-insensitive）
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

### 套用點

`ChatService::send()` 中，OpenAI 回應後：

```php
$sanitizer = $this->outputSanitizer ?? new OutputSanitizerService();
$reply = $sanitizer->check($rawReply);
if ($reply === null) {
    Log::warning('chat.output_sanitized', ['project_id' => $this->project->id]);
    $reply = (string) $this->project->rejection_tone;
}
```

## ChatService 整合

### 注入（constructor）

```php
public function __construct(
    private readonly Project               $project,
    private readonly ?IntentGuardService   $intentGuard = null,
    private readonly ?EmbeddingService     $embedding = null,
    private readonly ?RetrievalService     $retrieval = null,
    private readonly ?PiiMaskingService    $piiMasking = null,
    private readonly ?OutputSanitizerService $outputSanitizer = null,
)
```

### send() 執行流程

```
$userMessage
  → PiiMaskingService::mask()
  → IntentGuard::isInScope()
  → embedQuery → retrieval → ReplyTier::classify()
  → buildMessages() → OpenAI call
  → OutputSanitizerService::check()
      → null  → rejection_tone + Log::warning
      → string → 正常流程
  → DB persist + return
```

## 測試策略

### `PiiMaskingServiceTest`（Unit，6 tests）

每種 PII 類型一個測試：
- `test_masks_taiwan_id_number`
- `test_masks_mobile_number`
- `test_masks_credit_card`
- `test_masks_email`
- `test_masks_birthday`
- `test_masks_passport_number`

每個測試：`$this->assertSame('預期輸出', $service->mask('含 PII 輸入'))`

### `OutputSanitizerServiceTest`（Unit，4 tests）

- `test_clean_response_passes_through`
- `test_blocks_script_tag`
- `test_blocks_identity_anchor_leak`
- `test_blocks_eval_keyword`

### `ChatServiceTest`（Feature，新增 4 tests）

- `test_send_masks_pii_before_openai` — 含身分證的訊息，`Http::assertSent()` 驗證 payload 中已替換為 `[身分證]`
- `test_send_masks_email_before_openai` — email 遮蔽驗證
- `test_output_sanitizer_blocks_script_tag` — LLM 回傳 `<script>alert(1)</script>`，`send()` 回傳 `rejection_tone`
- `test_output_sanitizer_blocks_anchor_leak` — LLM 回傳含 HEAD anchor 前 30 字元，被攔截回傳 `rejection_tone`

## 新增/修改檔案

| 動作 | 檔案 | 職責 |
|------|------|------|
| Create | `app/Security/PiiMaskingService.php` | PII regex 遮蔽 |
| Create | `app/Security/OutputSanitizerService.php` | 輸出安全檢查 |
| Modify | `app/Chat/ChatService.php` | 注入兩個 service + send() 整合 |
| Create | `tests/Unit/PiiMaskingServiceTest.php` | 6 個 PII boundary 測試 |
| Create | `tests/Unit/OutputSanitizerServiceTest.php` | 4 個 sanitizer 測試 |
| Modify | `tests/Feature/ChatServiceTest.php` | 4 個新整合測試 |

## 不在本切片範圍

- Per-project 可設定 PII 類型開關
- PII 掃描 RAG document ingestion 前的文件內容
- Output sanitization 的自訂關鍵字清單（DB 管理）
- PII 攔截事件的稽核日誌（audit log）
