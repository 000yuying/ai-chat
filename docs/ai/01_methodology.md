# 01 開發方法論

## 1. 模組化開發 (Modular Development)
- **Actions**: 每個 AI 任務（如 `SummarizeText`, `GenerateVector`）應封裝為單一 Action。
- **Services**: 負責協調多個 Action 的業務流程。

## 2. 測試驅動 (Test Driven)
- 任何新的 AI 處理邏輯必須附帶 Feature Test。
- 使用 Mock 模擬 LLM API 回傳，確保 CI/CD 流程不消耗實際 Token。

## 3. 提示詞管理 (Prompt Engineering)
- 提示詞應視為「代碼」，版本化管理。
- 複雜提示詞應存儲於 `resource/prompts/` 目錄，並由專屬服務加載。

## 4. 監控與反饋
- 紀錄 AI 的 `max_retrieval_score`，用於持續優化 RAG 閾值。
- 定期分析 `usage_logs`，識別 Token 消耗異常。
