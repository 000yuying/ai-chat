# 2026-06-18 — RAG 檢索核心切片實作

- **執行者**：Claude（subagent-driven，每 task 實作+審查+最終 opus 整分支審查）
- **分支**：`feat/rag-retrieval`
- **對應**：[spec](../../specs/implementation/2026-06-18-rag-retrieval.md)、[plan](../../specs/implementation/2026-06-18-rag-retrieval-plan.md)

## 完成事項（2 task，4 commit）
1. `pgvector/pgvector` (^0.2.2) 套件 + `DocumentChunk.embedding` Vector cast + `config/rag.php`（`priority_boost`/`candidate_limit`）(`2b2d5d0`)
2. `App\Rag\RetrievalService`（cosine 相似度 + priority 加權）+ 檢索測試 (`0099276`)

## 關鍵設計
- **檢索**：候選依 cosine 距離(`<=>`)取 `candidate_limit`(50) 筆，再以 `final_score = (1 - distance) + priority × priority_boost`(0.1) 重排取 `limit`。`maxScore()` 回最大 similarity（供 ADR 0004 三段式回覆）。
- **租戶隔離靠 RLS 自動**：`RetrievalService` 不寫 project 過濾;JOIN `project_document`，RLS 把 chunks/pivot 過濾到當前專案。app_user(非-owner 非-superuser)受 RLS 約束。
- **輸入為已算好的向量**：文字→向量、embedding 生成屬下一切片。

## 關鍵實作決策（subagent deviation，經 controller 確認正確）
- 測試以 **app_user 連線 + 情境內 SET** 種子（非 spec 寫的 owner 連線）：因 owner-seed + app_user-read 在 RefreshDatabase 下有跨連線可見性問題;app_user 在 documents/chunks `WITH CHECK(true)` 下可種子，且在 production 相同角色/連線、live RLS 下驗證 → 反而更強。

## 驗收結果
- 4 檢索測試（相似度排序、priority boost 效應、RLS 隔離、maxScore+limit）+ 全套 **33/33 綠**;pint clean;phpstan 0。
- opus 最終審查：READY TO MERGE，無跨租戶檢索洩漏路徑。

## 下一步
- **embedding 生成切片**：chunking + embedding API（provider 抽象）+ 非同步 Queue 寫入 embedding + query 文字→向量。
