# 三段式回覆 + RAG 檢索注入設計

**日期：** 2026-06-23
**狀態：** 已確認，待實作

## 背景

依 ADR 0004，RAG 檢索結果的可信度與相似度分數高度相關。本切片同時完成：
1. **RAG 檢索注入**：`ChatService` 呼叫 `EmbeddingService` + `RetrievalService`，取得知識庫 chunks 與最高相似度分數。
2. **三段式回覆**：依 `max_retrieval_score` 決定回覆策略（High / Uncertain / Rejection）。

兩者耦合緊，合在同一切片，避免中間留下「有 score 但不用」的半成品狀態。

## 決策摘要

| 項目 | 決定 |
|------|------|
| 門檻來源 | `config/rag.php`（`.env` 覆蓋），全局兩個門檻 |
| Uncertain 行為 | 注入 RAG chunks + 在 system prompt 加 uncertainty instruction |
| RAG Rejection 行為 | 與 IntentGuard Rejection 相同：雙存 user + rejection_tone，不呼叫主 LLM |
| 測試隔離 | 建構子加可選 `?EmbeddingService` / `?RetrievalService` 注入 |

## 架構概覽

```
ChatService::send($conversation, $userMessage)
    │
    ├── config guard（現有）
    ├── IntentGuardService::isInScope()（現有）
    │
    ├── [NEW] EmbeddingService::embed($userMessage) → Vector
    │         失敗 → ChatException::upstreamFailed() (503)
    │
    ├── [NEW] RetrievalService::search($vector) → Collection<DocumentChunk>
    ├── [NEW] RetrievalService::maxScore($results) → ?float
    │
    ├── [NEW] ReplyTier::classify($score, $highThreshold, $uncertainThreshold)
    │     ├── Rejection（null 或 < uncertain_threshold）
    │     │     → persist user + persist rejection_tone
    │     │     → Log::info('chat.rag_rejected', ...)
    │     │     → return rejection_tone（不呼叫主 LLM）
    │     │
    │     ├── High（>= high_threshold）
    │     │     → buildMessages() 含 RAG 上下文
    │     │
    │     └── Uncertain（uncertain_threshold ≤ score < high_threshold）
    │           → buildMessages() 含 RAG 上下文 + uncertainty instruction
    │
    └── 主 LLM 呼叫（現有邏輯）
```

## 元件說明

### `ReplyTier` Enum

```php
namespace App\Enums;

enum ReplyTier {
    case High;
    case Uncertain;
    case Rejection;

    public static function classify(?float $score, float $highThreshold, float $uncertainThreshold): self
    {
        if ($score === null || $score < $uncertainThreshold) {
            return self::Rejection;
        }
        if ($score >= $highThreshold) {
            return self::High;
        }
        return self::Uncertain;
    }
}
```

### `config/rag.php` 新增

```php
'high_score_threshold'      => (float) env('RAG_HIGH_SCORE_THRESHOLD', 0.7),
'uncertain_score_threshold' => (float) env('RAG_UNCERTAIN_SCORE_THRESHOLD', 0.4),
```

### `ChatService` 建構子

```php
public function __construct(
    private readonly Project $project,
    private readonly ?IntentGuardService $intentGuard = null,
    private readonly ?EmbeddingService $embedding = null,
    private readonly ?RetrievalService $retrieval = null,
) {}
```

### `buildMessages()` 擴充

在 constitution（system prompt）之後、對話歷史之前，插入：

- **High / Uncertain**：
  ```
  以下是與問題相關的知識庫內容：
  {chunks 的 content 串接，以 \n\n---\n\n 分隔}
  ```
- **Uncertain 額外加**：
  ```
  以上資料可能不完整，請在回覆中標示不確定，並建議使用者提供更多說明。
  ```
- **Rejection**：不進入 buildMessages，直接短路回傳。

方法簽章變更：

```php
private function buildMessages(
    Conversation $conversation,
    ReplyTier $tier,
    Collection $chunks,
): array
```

### RAG Rejection log

```php
Log::info('chat.rag_rejected', [
    'project_id'  => $this->project->id,
    'max_score'   => $maxScore,
]);
```

## 錯誤處理

| 情境 | 處理 | 狀態碼 |
|------|------|--------|
| Embedding 生成失敗 | `ChatException::upstreamFailed()` | 503 |
| 檢索結果為空 | `maxScore` 回 `null` → Rejection tier（正常流程） | 200 |
| RAG Rejection | 雙存 user + rejection_tone，return | 200 |
| 主 LLM 失敗（High/Uncertain 路徑） | 現有 `upstreamFailed()` | 503 |

## 新增/修改檔案

| 動作 | 檔案 | 職責 |
|------|------|------|
| Create | `app/Enums/ReplyTier.php` | 三段分類 Enum + `classify()` |
| Modify | `config/rag.php` | 新增兩個門檻常數 |
| Modify | `app/Chat/ChatService.php` | 注入 Embedding/Retrieval、三段邏輯、buildMessages 擴充 |
| Create | `tests/Unit/ReplyTierTest.php` | `classify()` 四種輸入邊界 |
| Modify | `tests/Feature/ChatServiceTest.php` | 注入 mock Embedding/Retrieval，各 tier 路徑 |
| Modify | `tests/Feature/ChatApiTest.php` | E2E fake 區分 `/embeddings` / classifier / main LLM |

## 測試策略

### `ReplyTierTest`（Unit）
- `null` → `Rejection`
- `0.3`（低於 uncertain=0.4）→ `Rejection`
- `0.55`（介於 0.4–0.7）→ `Uncertain`
- `0.75`（高於 high=0.7）→ `High`
- 邊界值：`0.4` → `Uncertain`；`0.7` → `High`

### `ChatServiceTest`（Feature，注入 mock）
- **High 路徑**：chunks 文字出現在 buildMessages 的 system 訊息中；主 LLM 被呼叫；回傳 reply
- **Uncertain 路徑**：uncertainty instruction 出現在 system 訊息；主 LLM 被呼叫
- **RAG Rejection 路徑**：雙存 user + rejection_tone；主 LLM 未被呼叫；回傳 rejection_tone；log `chat.rag_rejected`
- **Embedding 失敗**：`Http::fake` 回 500 於 `/embeddings` → `ChatException`（503）

### `ChatApiTest`（E2E）
- `Http::fake` 閉包：
  - URL 含 `/embeddings` → embedding 回應
  - URL 含 `/chat/completions` + body 含 `intent classifier` → classifier 回應（in_scope true）
  - URL 含 `/chat/completions` 其他 → main LLM 回應
- 驗證 High 路徑正常回覆

## 不在本切片範圍

- Identity Anchoring（第三層安全，ADR 0003）
- Chunk 數量限制（top-K）的可配置化
- Uncertain 回覆語氣的 per-project 自訂（`uncertain_tone` 欄位）
- Embedding 非同步化（目前同步，Queue 留待後續）
