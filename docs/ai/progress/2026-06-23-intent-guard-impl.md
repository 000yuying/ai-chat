# 2026-06-23 Intent Guard 第二層安全實作完成

## 任務範疇

完成 Intent Guard 切片全部三個任務（Task 1–3），在 `feat/intent-guard` 分支上實作 ADR 0003 第二層安全防禦。

- **Task 1**: `projects.domain_scope` 欄位（migration + Project fillable + ProjectFactory 預設值）
- **Task 2**: `IntentGuardService`（gpt-4o-mini JSON mode，fail-closed，usage log 在驗證後才執行）
- **Task 3**: `ChatService` 整合（config guard 擴充 4 項、預檢短路、範疇外雙存 + rejection 回覆、mock guard 注入）

## 修改/新增檔案

| 動作 | 檔案 |
|------|------|
| Create | `database/migrations/2026_06_22_140000_add_domain_scope_to_projects.php` |
| Create | `app/Security/IntentGuardService.php` |
| Create | `tests/Feature/IntentGuardSchemaTest.php` |
| Create | `tests/Feature/IntentGuardServiceTest.php` |
| Modify | `app/Models/Project.php` |
| Modify | `database/factories/ProjectFactory.php` |
| Modify | `app/Chat/ChatService.php` |
| Modify | `tests/Feature/ChatServiceTest.php` |
| Modify | `tests/Feature/ChatApiTest.php` |

## 重要實作決策

- **Fail-closed**：IntentGuardService API 失敗 / 格式異常 → `ChatException::upstreamFailed()` (503)
- **Usage log 順序**：`Log::info('intent_guard.usage', ...)` 移至 JSON 驗證後，避免失敗呼叫灌水 Token 報表（fix commit `20d1939`）
- **mock guard 注入**：`ChatService` 建構子加可選 `?IntentGuardService $intentGuard = null`，測試隔離不打真 HTTP
- **E2E fake 閉包**：`Http::fake()` 用 body 含 `intent classifier` 區分分類呼叫與主 LLM 呼叫

## TDD 流程

採 subagent-driven development（每 task 一位 implementer + task review，opus 最終全分支 review）。

- Task 2 fix round 1：usage log 移至驗證後
- Task 3 review：out-of-scope ChatServiceTest 用 `assertNotSent(url)` 取代 `assertNothingSent()`

## 全套測試

90/90 綠（既有 77 + IntentGuardSchemaTest 2 + IntentGuardServiceTest 7 + ChatServiceTest 新增 3 + ChatApiTest 更新/新增 1）。

## Commits

- `3ce17aa` feat(security): projects.domain_scope 欄位（Intent Guard 範疇來源）
- `c71d56b` feat(security): IntentGuardService 意圖分類（gpt-4o-mini JSON mode，fail-closed）
- `20d1939` fix(security): IntentGuard 僅在回應驗證通過後才記 usage（避免失敗呼叫灌水報表）
- `96f65c5` feat(security): ChatService 整合 Intent Guard 預檢（範疇外回 rejection，省主 LLM）
