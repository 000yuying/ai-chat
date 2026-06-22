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

## Code Review 修正

採 subagent-driven development（每 task 一位 implementer + task review，最後一輪全分支 review，皆 opus/sonnet/haiku 依複雜度分派）。兩輪 fix：

- **Task 2 fix round 1**：空字串 API key 也擋下（原僅 `=== null`）；`test_send_throws_when_api_key_missing` 改 try/catch + `Http::assertNothingSent()`（避免 expectException 後的死斷言）；清理未用 import。
- **Final review fix round 2**：空/缺 constitution 視為「未設定 chat」→ 丟 `ChatException::notConfigured()`（500），避免靜默送出空 system prompt 而失去治理憲章（補 `test_send_throws_when_constitution_empty`）；`#[NoDiscard]` 在命名空間下原解析為 `App\…\NoDiscard`（靜默 no-op）→ ChatService + EmbeddingService 一併改為 `#[\NoDiscard]`，使 mandate 真正生效。

## 全套測試

77/77 綠（既有 58 + ChatException 2 + ChatService 9 + ChatApi 8）。

## Commits

- `e20c5ac` feat(chat): ChatException 攜帶 HTTP 狀態碼 + render 註冊
- `a398c6b` feat(chat): ChatService 呼叫 gpt-4o-mini + 訊息持久化 + usage 記錄
- `4f9145e` fix(chat): 拒絕空字串 API key + 鎖定 no-HTTP 不變量 + 清理未用 import
- `99ce2df` feat(chat): 路由 + SetProjectContext middleware + 建立對話端點
- `89e27f6` feat(chat): 發送訊息端點（多輪對話 + 跨租戶防護 + 錯誤碼）
- `4ea85f0` fix(chat): 空 constitution 擋下丟 500 + #[NoDiscard] 改用全域屬性
