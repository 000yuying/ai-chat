# 架構決策紀錄 (Architecture Decision Records)

本目錄記錄專案中**重要且不可輕易回頭**的架構決策。每份 ADR 回答：當時面臨什麼問題、做了什麼決定、為什麼、有什麼取捨。

## 與 MEMORY.md 的分工

- **ADR（本目錄）**：穩定、不變的「決策與理由」。一旦寫下原則上不修改，若決策被推翻則新增一份 `Superseded` 狀態的後續 ADR。
- **`docs/ai/MEMORY.md`**：動態的「進度與當前狀態」，會頻繁更新。

## 撰寫規範

- 檔名：`NNNN-簡短標題.md`（四位流水號，如 `0001-use-uuidv7.md`）。
- 每份只記錄**一個**決策。
- 狀態：`Proposed` → `Accepted` → 必要時 `Superseded by 00XX` / `Deprecated`。
- 新增決策時，於下方索引補一行。

## 索引

| # | 標題 | 狀態 |
|---|------|------|
| [0001](./0001-use-uuidv7.md) | 全面採用 UUIDv7 作為主鍵 | Accepted |
| [0002](./0002-multi-tenant-rag-isolation.md) | RAG 多租戶隔離與權重優先級檢索 | Accepted |
| [0003](./0003-three-layer-security.md) | 三層 AI 安全防禦架構 | Accepted |
| [0004](./0004-tiered-reply-by-similarity.md) | 基於相似度分數的三段式回覆 | Accepted |
| [0005](./0005-tech-stack.md) | 技術棧選型：Laravel 13 + PHP 8.5 + PG 18 | Accepted |
| [0006](./0006-multi-tenant-capable-framework.md) | 框架維持多租戶能力（單/多租戶部署皆支援） | Accepted |