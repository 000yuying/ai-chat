# 2026-06-23 — GET /documents/{document} 狀態查詢 API

- **執行者**：Claude
- **分支**：`main`（直接提交）

## 改動檔案

| 動作 | 檔案 |
|------|------|
| Modify | `app/Http/Controllers/DocumentController.php` |
| Modify | `routes/api.php` |
| Modify | `tests/Feature/DocumentControllerTest.php` |

## 完成事項

- **`DocumentController::show()`**：`GET /api/projects/{project}/documents/{document}` 回傳 `{ id, title, embedding_status }`。
- **Route**：`Route::get('documents/{document}', [DocumentController::class, 'show'])` 掛載在 `project.context` middleware 群組下，自動設定 RLS GUC。
- **2 個測試**：
  - `test_show_returns_document_with_embedding_status`：透過 POST 建立後 GET 查詢，驗證 status 為 `pending`。
  - `test_show_returns_404_for_unknown_document`：不存在 UUID 回傳 404。

## 重要實作決策

- `Document` 使用 route model binding，Laravel 自動在 RLS context 下查詢（`project.context` middleware 已設定 GUC），所以不存在/跨租戶的文件自動 404。
- 回應 schema 與 POST 201 一致，方便 polling embedding_status 直到 `completed`。

## Commits

- `34d16ae` feat(documents): GET /api/projects/{project}/documents/{document} 查詢 embedding_status
