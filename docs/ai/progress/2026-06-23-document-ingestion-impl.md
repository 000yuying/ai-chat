# 2026-06-23 Document Ingestion 實作完成

- **執行者**：Claude
- **分支**：`main`（直接提交）

## 改動檔案

| 動作 | 檔案 |
|------|------|
| Create | `app/Enums/EmbeddingStatus.php` |
| Create | `database/migrations/2026_06_23_000000_add_embedding_status_to_documents.php` |
| Modify | `app/Models/Document.php` |
| Modify | `database/factories/DocumentFactory.php` |
| Modify | `app/Jobs/GenerateDocumentEmbeddingsJob.php` |
| Create | `app/Documents/StoreDocumentAction.php` |
| Create | `app/Http/Controllers/DocumentController.php` |
| Modify | `routes/api.php` |
| Create | `tests/Unit/EmbeddingStatusTest.php` |
| Create | `tests/Feature/GenerateDocumentEmbeddingsJobTest.php` |
| Create | `tests/Feature/DocumentControllerTest.php` |

## 完成事項

- **`EmbeddingStatus` Enum**：`Pending / Processing / Completed / Failed`（PHP 8.5 backed string enum）
- **Migration**：`documents.embedding_status TEXT NOT NULL DEFAULT 'pending'`
- **`GenerateDocumentEmbeddingsJob`**：補 `Processing → Completed` 狀態轉換 + `failed(\Throwable): void` hook；**重要**：`handle()` 與 `failed()` 現在自行呼叫 `ProjectContext::setProject()` + `forget()`，確保 queue worker 在 RLS 下正確設定 GUC（Critical fix，原版在 queue 環境中靜默失敗）
- **`StoreDocumentAction`**：`DB::transaction()` 包裹 Document create + pivot insert，防止孤立文件；dispatch `GenerateDocumentEmbeddingsJob`
- **`DocumentController::store()`**：`POST /api/projects/{project}/documents`，回傳 `201 { id, title, embedding_status }`
- 全套 **113/113** 測試綠。

## 重要實作決策

- **Job 需自設 tenant GUC**：queue worker 無 HTTP middleware，`ProjectContext::setProject()` 必須在 `handle()` 開頭呼叫（`finally` 中 `forget()`），否則 RLS 讓所有 status update 靜默失效
- **dispatch 在 transaction 外**：`GenerateDocumentEmbeddingsJob::dispatch()` 放在 `DB::transaction()` 完成後，確保 pivot 已 commit 才觸發 Job

## Commits

- `38a33ef` feat(documents): EmbeddingStatus enum + documents.embedding_status 欄位
- `7bef821` feat(documents): GenerateDocumentEmbeddingsJob 補 status 轉換 + failed() hook
- `7ac87ca` feat(documents): StoreDocumentAction + DocumentController POST /documents
- `54f8185` fix(documents): Job tenant GUC + Action transaction + priority min:0

## 遺留 / 下一步

- `GET /api/projects/{project}/documents/{document}`（查詢 embedding_status）可在下一切片補上
- `RagEmbedCommand` 仍同步呼叫 `chunkAndEmbed()`，可改為 dispatch Job（獨立 PR）
