# 2026-06-23 — RagEmbedCommand Queue 化

- **執行者**：Claude
- **分支**：`main`（直接提交）

## 改動檔案

| 動作 | 檔案 |
|------|------|
| Modify | `app/Console/Commands/RagEmbedCommand.php` |

## 完成事項

- **`RagEmbedCommand`** 由同步呼叫 `EmbeddingService::chunkAndEmbed()` 改為 dispatch `GenerateDocumentEmbeddingsJob`，確保大量文件 embedding 生成走 Queue 非同步處理。
- 符合安全守則：大數據寫入與 Embedding 生成必須使用 Queue 非同步處理。

## 重要實作決策

- CLI 呼叫與 HTTP API 行為一致：兩者均 dispatch Job，確保 `embedding_status` 狀態機（Pending → Processing → Completed / Failed）正確流轉。
- Job 本身自行設定 `ProjectContext::setProject()` + `forget()`（queue worker 無 HTTP middleware）。

## Commits

- `18f9ca3` refactor(commands): RagEmbedCommand 改為 dispatch GenerateDocumentEmbeddingsJob
