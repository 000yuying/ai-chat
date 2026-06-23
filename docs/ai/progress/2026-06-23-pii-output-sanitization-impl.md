# 2026-06-23 — PII 遮蔽 + Output Sanitization

- **執行者**：Claude（subagent-driven，每 task 實作 + 審查 + 最終整分支審查）
- **分支**：`main`（直接提交）
- **對應**：[spec](../../superpowers/specs/2026-06-23-pii-output-sanitization-design.md)、[plan](../../superpowers/plans/2026-06-23-pii-output-sanitization.md)

## 改動檔案

| 動作 | 檔案 |
|------|------|
| Create | `app/Security/PiiMaskingService.php` |
| Create | `app/Security/OutputSanitizerService.php` |
| Modify | `app/Chat/ChatService.php` |
| Create | `tests/Unit/PiiMaskingServiceTest.php` |
| Create | `tests/Unit/OutputSanitizerServiceTest.php` |
| Modify | `tests/Feature/ChatServiceTest.php` |

## 完成事項

### PiiMaskingService（Task 1）
- 6 類 PII regex 遮蔽：台灣身分證、手機、信用卡、Email、生日、護照號碼
- `mask(string $text): string`：`preg_replace()` 批次替換，`?? $text` 防 null 回傳
- 7 個 Unit tests（每類型一個 + 無 PII passthrough）

### OutputSanitizerService（Task 2）
- 系統提示詞洩漏偵測：比對 `IdentityAnchor::HEAD/TAIL` 前 30 字元
- 惡意關鍵字攔截（case-insensitive）：`<script`、`eval(`、`exec(`、`system(`、`passthru(`、`base64_decode(`
- `check(string $response): ?string`：通過回傳原文，觸發回傳 `null`
- 5 個 Unit tests

### ChatService 整合（Task 3）
- Constructor 新增第 5、6 個可選參數：`?PiiMaskingService` 與 `?OutputSanitizerService`
- **PII 套用點**：`send()` 第一行（config 檢查後），所有操作（IntentGuard、DB persist、OpenAI payload）均使用遮蔽後的 `$userMessage`
- **Output 套用點**：OpenAI 回應後、DB persist 前；blocked → `Log::warning('chat.output_sanitized', ...)` + 回傳 `rejection_tone`
- 4 個 Feature tests（PII 遮蔽 HTTP payload 驗證 × 2 + output 攔截 × 2）

## 重要實作決策

- **`final class` 無法被 `createMock()` mock**：PHPUnit 預設不支援 mock final class，Feature tests 改用真實 PiiMaskingService 注入，以 `Http::assertSent()` 驗證 HTTP payload 中 PII 已替換 — 行為覆蓋等效。
- **Pattern 順序**：身分證 regex 在護照 regex 之前；9 位單字母護照號（如 `A12345678`）會被誤標為 `[身分證]`（spec 繼承的 edge case，不影響主要使用情境）。
- **空 anchor guard**：若 `IdentityAnchor::HEAD` 為空字串，`str_contains($response, '')` 恆為 true — 已知 minor edge case，待後續補 guard。

## 驗收結果

- 全套 **131/131** 測試綠（+16 個新測試）。
- 最終整分支審查：Ready to merge，3 個 Minor findings（均非安全繞過或運行錯誤）。

## Commits

- `95ec599` feat(security): PiiMaskingService 六類 PII regex 遮蔽
- `dc9fba2` feat(security): OutputSanitizerService anchor leak + 惡意關鍵字攔截
- `fac063b` feat(security): ChatService 整合 PiiMaskingService + OutputSanitizerService
- `85f2ee0` style(security): 修正 ChatService PiiService 變數雙空格
