# 實作切片設計：RAG 檢索核心 (RAG Retrieval Core)

- **日期**：2026-06-18
- **狀態**：Approved（待實作）
- **類型**：實作切片設計（第四個切片；RAG 引擎的第一片）
- **相關**：[ADR 0002 多租戶隔離+權重](../../decisions/0002-multi-tenant-rag-isolation.md)、[ADR 0004 三段式回覆](../../decisions/0004-tiered-reply-by-similarity.md)、[03 RAG 實作](../03_RAG_Implementation.md)、[RAG 知識庫資料層切片](./2026-06-18-db-rag-knowledge.md)

## 背景 (Context)

RAG 引擎是一條長 pipe（Input → 全局紅線 → 意圖預檢 → RAG 檢索 → Prompt 組裝 → LLM），橫跨安全層、檢索、LLM，過大需拆。本切片做**檢索核心**：給定一個**已算好的 query 向量** + 當前專案情境，回傳依「相似度 + priority 權重」排序的 chunks。embedding 生成、chunking、query 文字→向量、LLM、三段式回覆邏輯屬後續切片。本切片不依賴任何外部 API，完整可測。

## 前置決策 (Decisions)

| # | 決策 | 理由 |
|---|------|------|
| 1 | 首引擎切片 = **檢索核心**（pgvector cast + 相似度搜尋 + priority 加權） | 不需外部 provider，完整可測；是 embedding 生成/對話切片的基礎 |
| 2 | 用 **`pgvector/pgvector`** PHP 套件提供 `Vector` cast 與距離查詢 | 成熟標準，免自刻向量序列化 |
| 3 | 租戶隔離**靠既有 RLS 自動完成** | 檢索 chunks 時 RLS 已過濾到當前專案連結的文件（[資料層切片](./2026-06-18-db-rag-knowledge.md)） |
| 4 | 排序 = **相似度為主 + priority 加權**：候選先依 cosine 取 top-N，再以 `final_score = similarity + priority × boost` 排序 | ADR 0002「專案專屬 > 通用」；相似度主導避免高 priority 但不相關的填充 |
| 5 | RetrievalService 輸入為**已算好的 query 向量**（文字→向量留生成切片） | 切片邊界清晰；檢索與 embedding 生成分離 |
| 6 | 回傳帶額外屬性（`similarity`/`priority`/`final_score`）的 `DocumentChunk` 集合 + `maxScore` | 沿用 Eloquent；maxScore 供日後三段式回覆（ADR 0004） |

## 範圍 (Scope)

### 組件 A：依賴與設定

- `composer require pgvector/pgvector`（容器內 `sail composer`）。
- `config/rag.php` 新增：
  - `priority_boost`（`(float) env('RAG_PRIORITY_BOOST', 0.1)`）
  - `candidate_limit`（`(int) env('RAG_CANDIDATE_LIMIT', 50)`）
- `.env.example` 加 `RAG_PRIORITY_BOOST=0.1`、`RAG_CANDIDATE_LIMIT=50`。

### 組件 B：DocumentChunk 向量 cast

- `app/Models/DocumentChunk.php`：`embedding` 加入 `$fillable`；`casts()` 加 `'embedding' => Vector::class`（`Pgvector\Laravel\Vector`）。

### 組件 C：RetrievalService

`App\Rag\RetrievalService`：

```php
public function search(Vector|array $queryEmbedding, int $limit = 5): Collection
```

- 將輸入正規化為 pgvector 可用的向量字面值。
- 查詢（單一 SQL，經預設 app_user 連線 → RLS 自動套用）：
  ```sql
  SELECT dc.*,
         (1 - (dc.embedding <=> :q)) AS similarity,
         pd.priority AS priority,
         (1 - (dc.embedding <=> :q)) + (pd.priority * :boost) AS final_score
  FROM document_chunks dc
  JOIN project_document pd ON pd.document_id = dc.document_id
  WHERE dc.embedding IS NOT NULL
  ORDER BY dc.embedding <=> :q            -- 候選依相似度
  LIMIT :candidate_limit
  ```
  外層（或 PHP 端）再依 `final_score` 由大到小排序，取前 `limit`。
- `<=>` 為 pgvector cosine 距離（0=相同）；`similarity = 1 - distance`。
- 回傳 `Collection<DocumentChunk>`，每個 chunk 帶 `similarity`、`priority`、`final_score` 屬性（依 `final_score` 由大到小）。
- 另提供 `public function maxScore(Collection $results): ?float`：回傳結果中最大的 `similarity`（空集合回 `null`），供日後三段式回覆（ADR 0004）判斷。
- **租戶隔離**：`document_chunks` 與 `project_document` 均受 RLS 約束於當前專案情境；JOIN 自然只取當前專案連結的文件與其 priority。

### 測試（TDD，`tests/Feature`）

> 以 owner 連線種入資料（含 1536 維稀疏向量，helper 產生）；以 app_user（預設）情境下呼叫 RetrievalService 驗證。向量用「少數索引設值、其餘 0」以使 cosine 排序可預測。

1. **相似度排序**：query 向量與 chunkA 完全對齊（similarity≈1）、與 chunkB 部分對齊（較低）；priority 相同 → A 排在 B 前。
2. **priority 加權效應**：chunkB 相似度略低於 chunkA，但 B 的 priority 高；在 boost 下 B 的 `final_score` 超過 A → B 排前。驗證 boost 確實生效。
3. **RLS 隔離**：另一專案的文件/chunks 不出現在當前專案的檢索結果。
4. **maxScore**：回傳結果的最大 similarity 正確。
5. **limit**：回傳數量不超過 `limit`。

## 驗收條件 (Acceptance)

1. `pgvector/pgvector` 安裝；`DocumentChunk.embedding` 可經 Eloquent 讀寫為向量。
2. RetrievalService 依相似度 + priority 加權回傳排序 chunks，數量受 `limit` 限制。
3. priority boost 效應測試通過（高 priority 可適度上推）。
4. RLS 隔離於檢索中成立（他專案 chunks 不返回）。
5. `sail artisan test` 全綠；`pint --test`、`phpstan analyse` clean。

## 不在範圍 (Out of Scope)

- ❌ embedding **生成**（chunking、呼叫 embedding API、非同步 Queue）—— 下一切片。
- ❌ query **文字→向量**（輸入為已算好的向量）。
- ❌ LLM 調用、Prompt 組裝、三段式回覆**邏輯**（本切片僅回傳 maxScore 供判斷）。
- ❌ 安全層（global_redlines、意圖預檢）。
- ❌ HNSW 索引調參、效能壓測（維運/後續）。

## 風險與注意 (Risks)

- **pgvector-php 版本相容**：確認套件支援 PHP 8.5 / Laravel 13；`composer require` 若衝突，停下回報（勿 `--ignore-platform-reqs`）。
- **HNSW 近似性**：HNSW 為近似最近鄰；小資料量（測試）下結果穩定，但理論上非精確。測試用可控稀疏向量，差異明顯，不受近似影響。
- **候選後再加權的順序**：先 cosine 取 top-N 候選、再用 final_score 重排——若 candidate_limit 太小可能漏掉「相似度中等但高 priority」者。預設 50 對小知識庫足夠；大規模於後續調校。
- **1536 維測試向量**：以 helper 產生（array_fill(0,1536,0) 後設少數索引），避免手寫巨量陣列。
