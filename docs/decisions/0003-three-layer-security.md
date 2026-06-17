# 0003 — 三層 AI 安全防禦架構

- **狀態**：Accepted
- **相關**：[`docs/specs/02_AI_Prompt_Safety.md`](../specs/02_AI_Prompt_Safety.md)、[`docs/specs/04_Security_Hardening.md`](../specs/04_Security_Hardening.md)

## 背景 (Context)

對外的 LLM 對話面臨提示詞注入 (prompt injection)、越權誘導、身分混淆與 PII 外洩等 AI 特有風險。單點防禦（僅靠系統提示詞）容易被繞過，需縱深防禦 (defense in depth)。

## 決策 (Decision)

採用三層防禦架構，請求須依序通過：

1. **全局紅線 (Global Redline)**：最外層硬性規則，攔截明確違規與危險意圖（由 `GlobalGuardian` / `GlobalRedlineMiddleware` 執行）。
2. **意圖預檢 (Intent Guard)**：在進入 RAG 前判定使用者意圖是否落在專案服務範疇，過濾越權與離題誘導。
3. **身分定著 (Identity Anchoring)**：於最終提示詞中固化助手身分與專案憲法，抵抗角色劫持。

## 取捨與後果 (Consequences)

- ✅ 縱深防禦，單層被繞過仍有後續攔截。
- ✅ 各層職責單一，便於獨立測試與調整。
- ⚠️ 每層都增加一次處理（可能含模型調用），須留意延遲與 Token 成本，預檢層應盡量輕量。
- ⚠️ 三層規則需版本化管理，避免彼此衝突或重複攔截。