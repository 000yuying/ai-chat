# 02 Agent 移交規範 (Agent Handoff)

為了確保多個 Agent（如 Gemini, Claude, Cursor）能無縫協作，請遵循以下移交流程。

## 📥 接入任務 (Task Entry)
任何 Agent 在開始工作前，**必須** 依序執行以下步驟：
1. **讀取規範**：閱讀 `docs/ai/00_core_mandates.md` 了解本專案的底線。
2. **獲取上下文**：閱讀 `docs/ai/MEMORY.md` 了解目前進度與決策。
3. **確認計畫**：在 `docs/specs/` 中找到對應的功能設計。

## ⚙️ 執行要求 (Execution)
- **遵循 Action 模式**：邏輯必須封裝在單一職責的 Action 類別中。
- **類型安全**：嚴格遵守 PHP 8.5 強型別與 Enum 使用。
- **不遺忘**：關鍵回傳必須使用 `#[NoDiscard]` 標註。

## 📤 完成任務 (Task Exit)
任務結束前，**必須** 完成以下動作：
1. **更新記憶**：修改 `docs/ai/MEMORY.md`，更新「已完成事項」並填寫「下一步建議」。
2. **代碼驗證**：執行 `php artisan test` 與代碼格式檢查。
3. **Git 提交**：使用 Conventional Commits 格式（如 `feat(rag): ...`）。
4. **移交總結**：在對話最後提供簡短的總結，說明修改了哪些檔案、解決了什麼問題。

## 🤝 協作金律
- **不要猜測**：若規格不明，請停下來詢問人類用戶。
- **最小化改動**：除非必要，否則不要重構非任務範疇內的正常代碼。
- **防禦性程式碼**：所有 AI 相關的操作都必須考慮到 Exception 處理與 Token 節流。
