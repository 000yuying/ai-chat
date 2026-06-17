# 0004 — 基於相似度分數的三段式回覆

- **狀態**：Accepted
- **相關**：[0002 RAG 隔離](./0002-multi-tenant-rag-isolation.md)、[`docs/specs/03_RAG_Implementation.md`](../specs/03_RAG_Implementation.md)

## 背景 (Context)

RAG 檢索結果的可信度與相似度分數高度相關。若無論分數高低都讓模型「盡力回答」，在知識庫缺乏相關資料時會產生幻覺 (hallucination)，傷害可信度。

## 決策 (Decision)

依檢索的最高相似度分數 (`max_retrieval_score`)，採三段式回覆策略：

1. **High Confidence（高分）**：直接基於檢索內容作答。
2. **Uncertain（中間區間）**：作答並明確標示不確定、或要求使用者補充澄清。
3. **Rejection（低分）**：拒答並引導，明說知識庫無相關資料，絕不杜撰。

## 取捨與後果 (Consequences)

- ✅ 以可信度為界，大幅降低低相關情境的幻覺。
- ✅ `max_retrieval_score` 同時作為監控指標，可持續校準 RAG 閾值。
- ⚠️ 兩個分數門檻需依實際資料分布調校，過高會頻繁拒答、過低會放任幻覺。
- ⚠️ 門檻應可配置，不同專案的知識密度可能需要不同設定。