# Embedding 生成切片設計

**日期：** 2026-06-22
**狀態：** 已確認，待實作

## 背景

RAG 檢索核心（`RetrievalService`）已完成，接受 `Vector` 輸入進行 cosine 相似度搜尋。本切片補齊 embedding 生成的完整鏈路：document chunking → OpenAI API → 寫入 `document_chunks.embedding`，以及 query 文字 → Vector 轉換。

## 決策摘要

| 項目 | 決定 |
|------|------|
| Embedding Provider | OpenAI `text-embedding-3-small`（1536 維） |
| Chunking 策略 | 固定 512 token（`str_word_count` 近似） |
| API Key 管理 | 每個 Project 獨立，加密存於 `projects.openai_api_key` |
| 觸發方式 | 手動 dispatch（attach project 後）+ Artisan re-embed command |
| Job 重試 | `$tries = 3`，失敗進 `failed_jobs` |
| HTTP Client | Laravel `Http::` facade，不引入 openai-php SDK |

## 架構概覽

```
Controller/Service
    │ attach Document to Project
    │
    ▼
GenerateDocumentEmbeddingsJob (Queue)
    │ handle()
    ▼
EmbeddingService($project)
    ├── chunkAndEmbed($document)
    │       ├── 切塊 → 清空舊 chunks → 寫入 document_chunks
    │       └── 對每塊呼叫 OpenAI → 寫回 embedding，Log usage
    └── embedQuery($query) → Vector
            └── 呼叫 OpenAI → 回傳 Vector 供 RetrievalService 使用

Artisan: rag:embed {document_id} {project_id}
    └── 同步呼叫 EmbeddingService::chunkAndEmbed()
```

## 資料模型變更

### Migration：`add_openai_api_key_to_projects`

```php
$table->text('openai_api_key')->nullable();
```

### `Project` model cast

```php
'openai_api_key' => 'encrypted',
```

## 新增檔案

| 檔案 | 職責 |
|------|------|
| `app/Rag/EmbeddingService.php` | chunking + OpenAI 呼叫 + query embedding |
| `app/Jobs/GenerateDocumentEmbeddingsJob.php` | 非同步包裝 EmbeddingService，$tries=3 |
| `app/Console/Commands/RagEmbedCommand.php` | `rag:embed` 同步補跑 |
| `app/Exceptions/EmbeddingException.php` | 語意化例外 |
| migration | `projects` 加 `openai_api_key` 欄位 |

## EmbeddingService 方法簽名

```php
class EmbeddingService
{
    public function __construct(private readonly Project $project) {}

    #[NoDiscard]
    public function chunkAndEmbed(Document $document): void {}

    #[NoDiscard]
    public function embedQuery(string $query): Vector {}
}
```

## 錯誤處理

| 情境 | 處理方式 |
|------|----------|
| OpenAI HTTP 4xx/5xx | 拋 `EmbeddingException`，Job 重試 |
| `openai_api_key` 為 null | Job 開頭 guard，立即 `$this->fail()`，不重試 |
| 空文件（chunking 結果為空） | 提早 return，不呼叫 API |

## 測試策略

- `EmbeddingServiceTest` — mock `Http`，驗證 chunking、embedding 寫入、usage log
- `GenerateDocumentEmbeddingsJobTest` — `$tries=3`、api_key null 時 fail
- `RagEmbedCommandTest` — Artisan command 正確帶參數
- Feature test — attach 後 Job 被 dispatch（`Queue::fake()`）

## 不在本切片範圍

- Token 計費 pipeline（留至 API 開發切片）
- Provider 抽象層（目前只有 OpenAI，有需求再拆）
- 安全層（`GlobalGuardian` 掃描）
