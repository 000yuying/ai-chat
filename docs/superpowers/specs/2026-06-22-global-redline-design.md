# Global Redline 安全層設計

**日期：** 2026-06-22
**狀態：** 已確認，待實作

## 背景

依 ADR 0003 三層 AI 安全防禦架構，本切片實作第一層「全局紅線（Global Redline）」。最外層硬性規則，攔截明確違規意圖，不需 LLM 呼叫，延遲低、成本零。

## 決策摘要

| 項目 | 決定 |
|------|------|
| 範圍 | 第一層 Global Redline，不含 Intent Guard / Identity Anchoring |
| 規則格式 | 關鍵字清單（Redis SET，小寫存放） |
| 攔截回應 | 固定 403 `{"error": "Request blocked by content policy."}` |
| Source of Truth | `config/redlines.php`，版本控制 |
| 載入方式 | `redline:sync` Artisan command 推入 Redis |

## 架構概覽

```
HTTP Request (含 message 欄位)
    │
    ▼
GlobalRedlineMiddleware
    │ RedlineService::check($text)
    ├── true  → 403 {"error": "Request blocked by content policy."}
    └── false → $next($request)

RedlineService
    ├── check(string $text): bool
    │       └── 小寫分詞 → Redis SISMEMBER 'global_redlines'
    └── sync(array $keywords): void
            └── Redis DEL → Redis SADD

config/redlines.php['keywords']
    └── redline:sync → RedlineService::sync()
```

## 元件說明

### `config/redlines.php`

```php
return [
    'keywords' => [], // 初始空，由維運人員填入
];
```

### `RedlineService`

```php
namespace App\Security;

class RedlineService
{
    private const REDIS_KEY = 'global_redlines';

    public function check(string $text): bool {}  // true = 攔截
    public function sync(array $keywords): void {}
}
```

**`check()` 邏輯：**
- 將 `$text` 轉小寫，以 `preg_split('/\s+/', trim(...))` 切詞
- 對每個詞呼叫 `Redis::sismember(self::REDIS_KEY, $word)`
- 任一命中回傳 `true`；Redis 例外時 fail-open（回傳 `false`）+ Log::warning

**`sync()` 邏輯：**
- `Redis::del(self::REDIS_KEY)`
- `Redis::sadd(self::REDIS_KEY, ...$lowercaseKeywords)`（全部轉小寫）

### `GlobalRedlineMiddleware`

```php
namespace App\Http\Middleware;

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

- `message` 欄位缺失或空字串 → 直接放行

### `redline:sync` Artisan Command

```
php artisan redline:sync
```

- 讀 `config('redlines.keywords')`
- 呼叫 `RedlineService::sync()`
- 輸出：`Synced N keywords to Redis.`
- 失敗時 exit code 1

## 錯誤處理

| 情境 | 處理 |
|------|------|
| Redis 連線失敗（check） | fail-open（回傳 false）+ Log::warning |
| Redis 連線失敗（sync） | 拋例外，command exit 1 |
| `message` 欄位缺失 | 直接放行，不呼叫 Redis |

## 新增檔案

| 檔案 | 職責 |
|------|------|
| `config/redlines.php` | 關鍵字 source of truth |
| `app/Security/RedlineService.php` | Redis 操作封裝 |
| `app/Http/Middleware/GlobalRedlineMiddleware.php` | HTTP 攔截層 |
| `app/Console/Commands/RedlineSyncCommand.php` | `redline:sync` |

## 測試策略

- `RedlineServiceTest` — mock Redis，驗證命中/未命中、大小寫不分、sync del+sadd、Redis 例外 fail-open
- `GlobalRedlineMiddlewareTest` — mock RedlineService，驗證 403、放行、message 缺失放行
- `RedlineSyncCommandTest` — 驗證讀 config、呼叫 sync、印出筆數

## 不在本切片範圍

- 第二層 Intent Guard（留至 Chat API 切片）
- 第三層 Identity Anchoring
- PII 遮蔽 Middleware
- Token 頻率限流
