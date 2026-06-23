# 2026-06-23 三段式回覆 + RAG 檢索注入實作完成

## 任務範疇

完成三段式回覆切片（Task 1–2），在 `feat/tiered-reply` 分支上實作 ADR 0004：

- **Task 1**: `ReplyTier` enum（`classify()` pure static method）+ `config/rag.php` 門檻常數
- **Task 2**: `ChatService` 整合 `EmbeddingService` + `RetrievalService`，依 `max_retrieval_score` 三段分支（High/Uncertain/Rejection），`buildMessages()` 擴充注入 RAG chunks + uncertainty instruction

## 修改/新增檔案

| 動作 | 檔案 |
|------|------|
| Create | `app/Enums/ReplyTier.php` |
| Create | `tests/Unit/ReplyTierTest.php` |
| Modify | `config/rag.php` |
| Modify | `.env.example` |
| Modify | `app/Chat/ChatService.php` |
| Modify | `tests/Feature/ChatServiceTest.php` |
| Modify | `tests/Feature/ChatApiTest.php` |

## 重要實作決策

- **門檻值**：`RAG_SCORE_HIGH=0.80`、`RAG_SCORE_LOW=0.50`（對齊 `docs/specs/03_RAG_Implementation.md`）
- **E2E seedChunk**：`project_document` 有 UUID PK，`attach()` 不自動生成，改用 `DB::table()->insert()` + `Str::orderedUuid()`
- **config() fallback 移除**：`ChatService` 的 `config('rag.*')` 不帶 hardcode fallback，確保 config 是唯一來源
- **mock 注入模式**：建構子加可選 `?EmbeddingService` / `?RetrievalService`，與既有 `?IntentGuardService` 同模式

## Final Review 修正

全分支 review（opus）發現兩個 Important：
1. env key 命名與 spec/`.env.example` 不符（`RAG_HIGH_SCORE_THRESHOLD` → `RAG_SCORE_HIGH`）— fix commit `1b8d753`
2. `config()` fallback 殘留舊門檻 0.7/0.4 — fix commit `c86a9bb`

## 全套測試

101/101 綠（原 90 + ReplyTierTest 6 + ChatServiceTest 新增 5）

## Commits

- `dddb744` feat(enums): ReplyTier classify() + rag config 門檻常數
- `94d188c` feat(chat): RAG 檢索注入 + 三段式回覆（High/Uncertain/Rejection by max_score）
- `1b8d753` fix(config): 對齊 RAG threshold env key 與 spec 門檻值（0.8/0.5）
- `c86a9bb` fix(chat): 移除 config() fallback 中與 spec 不一致的舊門檻值（0.7/0.4）
