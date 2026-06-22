# 2026-06-22 Chat API Core 實作完成

## 任務範疇

完成 Chat API Core 切片的全部四個任務（Task 1–4），在 `feat/chat-api-core` 分支上實作：

- **Task 1**: `ChatException` 自訂例外 + `render()` HTTP 響應映射（500/503）
- **Task 2**: `ChatService::send(Conversation, string): string`（多輪對話、Token 追蹤、OpenAI HTTP 串接）
- **Task 3**: `SetProjectContext` middleware（`project.context` alias）+ `ChatController::createConversation` + 路由
- **Task 4**: `ChatController::sendMessage` + messages 路由（多輪對話 + 跨租戶防護 + 錯誤碼）

## 修改檔案（Task 4）

- `app/Http/Controllers/ChatController.php` — 新增 `sendMessage` 方法與 3 個 `use` 匯入
- `routes/api.php` — 新增 `POST conversations/{conversation}/messages` 路由
- `tests/Feature/ChatApiTest.php` — 新增 5 個測試方法與 3 個 `use` 匯入

## TDD 流程

- RED: 4 新增測試失敗（route 不存在），3 既有測試通過
- GREEN: 加入路由 + 方法後，8/8 ChatApiTest 通過
- 全套: 76/76 通過，無回歸

## Commit

`89e27f6 feat(chat): 發送訊息端點（多輪對話 + 跨租戶防護 + 錯誤碼）`
